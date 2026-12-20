#!/usr/bin/env python3
"""Bounded, read-only personal workload inventory; never changes AWS or calls billed Cost Explorer."""
import collections
import datetime
import json
import os
import re
import subprocess
from pathlib import Path

ACCOUNT = "466401734428"
REGION = "af-south-1"
ENVIRONMENT = "waithaka-ndegwa-production"
NETWORK_STACK = "waithaka-network"
DATA_STACK = "waithaka-ndegwa-production-466401734428-data"
DOMAINS = {"waithakandegwa.com", "www.waithakandegwa.com",
           "waithakandegwa.co.ke", "www.waithakandegwa.co.ke"}

# No CLI command accepts external input or performs mutation; use a finite
# operation allowlist as a second boundary in addition to the OIDC session policy.
ALLOWED = {
    ("sts", "get-caller-identity"), ("cloudformation", "describe-stacks"),
    ("cloudformation", "describe-stack-resource"),
    ("elasticbeanstalk", "describe-environments"), ("ec2", "describe-instances"),
    ("ec2", "describe-nat-gateways"), ("ec2", "describe-volumes"),
    ("ec2", "describe-addresses"), ("rds", "describe-db-instances"),
    ("elbv2", "describe-load-balancers"), ("elb", "describe-load-balancers"),
    ("rds", "describe-db-instance-automated-backups"), ("rds", "describe-db-snapshots"),
    ("route53", "list-hosted-zones"), ("cloudfront", "list-distributions"),
}

def aws(service, operation, *args):
    if (service, operation) not in ALLOWED:
        raise ValueError("Operation is not allowlisted.")
    try:
        proc = subprocess.run(
            ["aws", service, operation, *args, "--region", REGION, "--output", "json",
             "--no-cli-pager", "--cli-connect-timeout", "8", "--cli-read-timeout", "15"],
            text=True, capture_output=True, timeout=50, check=False,
        )
        if proc.returncode:
            match = re.search(r"An error occurred \(([A-Za-z0-9_.-]{1,80})\)", proc.stderr)
            return None, match.group(1) if match else "command_failed"
        return json.loads(proc.stdout), None
    except subprocess.TimeoutExpired:
        return None, "timeout"
    except (OSError, ValueError):
        return None, "unavailable"

def count_by(rows, keys):
    """Count only projected cost dimensions; no identifiers, tags, IPs or secrets."""
    counter = collections.Counter(tuple(str(row.get(k, "unknown")) for k in keys) for row in rows)
    return [dict(zip(keys, values), count=count) for values, count in sorted(counter.items())]

def recovery_metadata(row, checked):
    """Describe backup configuration and the provider-reported recovery point, not restore success."""
    retention = row.get("BackupRetentionPeriod")
    valid_retention = type(retention) is int and 0 <= retention <= 35
    out = {"backup_retention_days": retention if valid_retention else None,
           "encrypted": row.get("StorageEncrypted") if type(row.get("StorageEncrypted")) is bool else None,
           "deletion_protection": row.get("DeletionProtection") if type(row.get("DeletionProtection")) is bool else None,
           "latest_restorable_utc": None, "reported_recovery_point_age_seconds": None,
           "recovery_rehearsal": "not_performed"}
    if not valid_retention:
        return dict(out, status="unavailable", reason="backup_retention_unavailable")
    if retention == 0:
        return dict(out, status="disabled", reason="automated_backups_disabled")
    raw = row.get("LatestRestorableTime")
    if not isinstance(raw, str):
        return dict(out, status="unavailable", reason="latest_restorable_time_unavailable")
    try:
        point = datetime.datetime.fromisoformat(raw.replace("Z", "+00:00"))
        if point.tzinfo is None or point.utcoffset() is None or point > checked:
            raise ValueError("Invalid recovery point")
        point = point.astimezone(datetime.timezone.utc)
    except (TypeError, ValueError, OverflowError):
        return dict(out, status="unavailable", reason="invalid_recovery_point")
    return dict(out, status="reported", latest_restorable_utc=point.isoformat(),
                reported_recovery_point_age_seconds=int((checked-point).total_seconds()))

def restore_window(data, resource_id, checked):
    """Project only the exact database's provider-reported automated backup window."""
    rows = data["DBInstanceAutomatedBackups"]
    if (data.get("Marker") or data.get("NextToken")) or not isinstance(rows, list) or len(rows) > 100:
        raise ValueError("Unexpected automated-backup inventory")
    if any(not isinstance(r, dict) or not isinstance(r.get("DbiResourceId"), str) or not r["DbiResourceId"].strip() for r in rows):
        return {"status":"unavailable","reason":"backup_identity_unconfirmed"}
    matches = [r for r in rows if r.get("DbiResourceId") == resource_id]
    # A retained backup for an earlier database with the same name is ambiguous.
    if len(matches) != 1:
        return {"status":"unavailable","reason":"unique_backup_window_not_confirmed"}
    window = matches[0].get("RestoreWindow") or {}
    def stamp(key):
        v=window.get(key)
        if not isinstance(v,str): raise ValueError("Missing recovery window")
        d=datetime.datetime.fromisoformat(v.replace("Z","+00:00"))
        if d.tzinfo is None or d.utcoffset() is None or d>checked: raise ValueError("Invalid recovery window")
        return d.astimezone(datetime.timezone.utc)
    try:
        earliest, latest=stamp("EarliestTime"),stamp("LatestTime")
        if earliest>latest: raise ValueError("Invalid recovery window order")
    except (ValueError,TypeError,OverflowError):
        return {"status":"unavailable","reason":"invalid_or_incomplete_restore_window"}
    return {"status":"reported","earliest_restorable_utc":earliest.isoformat(),
            "latest_restorable_utc":latest.isoformat(),"latest_age_seconds":int((checked-latest).total_seconds()),
            "window_seconds":int((latest-earliest).total_seconds()),"restore_tested":False}

def snapshot_metadata(data, resource_id, checked):
    """Count only current available snapshots for the exact scoped identifier."""
    rows=data["DBSnapshots"]
    if (data.get("Marker") or data.get("NextToken")) or not isinstance(rows,list) or len(rows)>100:
        return {"status":"unavailable","reason":"complete_snapshot_inventory_not_confirmed"}
    if any(not isinstance(r, dict) or not isinstance(r.get("DbiResourceId"), str) or not r["DbiResourceId"].strip() for r in rows):
        return {"status":"unavailable","reason":"snapshot_identity_unconfirmed"}
    matches=[r for r in rows if r.get("DbiResourceId")==resource_id]
    available=[]
    unencrypted=unknown_encryption=0
    for r in matches:
        if not isinstance(r.get("Status"),str) or not r["Status"].strip():
            return {"status":"unavailable","reason":"snapshot_state_unconfirmed"}
        if r.get("Status")!="available": continue
        # The source instance's setting alone cannot establish snapshot encryption.
        if r.get("Encrypted") is False:
            unencrypted+=1
        elif r.get("Encrypted") is not True:
            unknown_encryption+=1
        raw=r.get("SnapshotCreateTime")
        if not isinstance(raw,str): return {"status":"unavailable","reason":"snapshot_time_unavailable"}
        d=datetime.datetime.fromisoformat(raw.replace("Z","+00:00"))
        if d.tzinfo is None or d.utcoffset() is None or d>checked: raise ValueError("Invalid snapshot timestamp")
        available.append(d.astimezone(datetime.timezone.utc))
    return {"status":"observed","snapshot_count":len(matches),"available_count":len(available),
            "available_unencrypted_count":unencrypted,"available_encryption_unknown_count":unknown_encryption,
            "latest_available_utc":max(available).isoformat() if available else None,
            "latest_available_age_seconds":int((checked-max(available)).total_seconds()) if available else None,
            "restore_tested":False}

# The 24-hour review threshold matches the existing migration backup guard.
# These are diagnostic thresholds, not an approved contractual RPO or RTO.
RECOVERY_REVIEW_MAX_AGE_SECONDS = 86400
RECOVERY_READ_SKEW_SECONDS = 900

def recovery_evidence_assessment(sections):
    """Reconcile independently observed recovery metadata without asserting a restore."""
    point = sections.get("database_recovery_point", {})
    window = sections.get("database_restore_window", {})
    auto = sections.get("database_automated_snapshots", {})
    manual = sections.get("database_manual_snapshots", {})
    blockers, review, unavailable = [], [], []

    def check_age(record, key, label):
        age = record.get(key)
        if type(age) is not int or age < 0:
            unavailable.append(label + "_age_unavailable")
            return None
        if age > RECOVERY_REVIEW_MAX_AGE_SECONDS:
            blockers.append(label + "_older_than_review_threshold")
        return age

    if point.get("status") == "disabled":
        blockers.append("automated_backups_disabled")
    elif point.get("status") != "reported":
        unavailable.append("recovery_point_unavailable")
    if point.get("encrypted") is False:
        blockers.append("database_not_encrypted")
    elif point.get("encrypted") is not True:
        unavailable.append("database_encryption_unconfirmed")
    if point.get("deletion_protection") is False:
        review.append("database_deletion_protection_disabled")
    elif point.get("deletion_protection") is not True:
        unavailable.append("deletion_protection_unconfirmed")
    retention = point.get("backup_retention_days")
    if type(retention) is int and 0 <= retention <= 35:
        if retention == 0 and "automated_backups_disabled" not in blockers:
            blockers.append("automated_backups_disabled")
    else:
        unavailable.append("retention_unconfirmed")

    point_age = check_age(point, "reported_recovery_point_age_seconds", "recovery_point") if point.get("status") == "reported" else None
    window_age = None
    if window.get("status") != "reported":
        unavailable.append("restore_window_unavailable")
    else:
        window_age = check_age(window, "latest_age_seconds", "restore_window")
        span = window.get("window_seconds")
        if type(span) is not int or span < 0:
            unavailable.append("restore_window_span_unavailable")
        elif span == 0:
            review.append("restore_window_has_no_observed_span")
        # Sequential reads are not expected to be identical, but materially
        # inconsistent observations must not be treated as confirmed coverage.
        if point_age is not None and window_age is not None and abs(point_age-window_age) > RECOVERY_READ_SKEW_SECONDS:
            review.append("independent_recovery_points_disagree")

    for label, record in (("automated_snapshots", auto), ("manual_snapshots", manual)):
        count = record.get("available_count")
        total = record.get("snapshot_count")
        if record.get("status") != "observed" or type(count) is not int or type(total) is not int or not 0 <= count <= total:
            unavailable.append(label + "_inventory_unavailable")
        elif count == 0:
            # A manual snapshot is not a prerequisite for point-in-time restore.
            review.append(label + "_none_observed")
        else:
            unencrypted = record.get("available_unencrypted_count")
            unknown = record.get("available_encryption_unknown_count")
            if type(unencrypted) is int and unencrypted > 0:
                blockers.append(label + "_unencrypted")
            if (type(unencrypted) is not int or type(unknown) is not int or
                    not 0 <= unencrypted <= count or unknown != 0):
                unavailable.append(label + "_encryption_unconfirmed")
            age = record.get("latest_available_age_seconds")
            if type(age) is not int or age < 0:
                unavailable.append(label + "_age_unavailable")
            elif label == "automated_snapshots" and age > RECOVERY_REVIEW_MAX_AGE_SECONDS:
                review.append(label + "_older_than_review_threshold")

    status = "blocked" if blockers else "review_required" if review or unavailable else "metadata_consistent"
    return {"status": status, "blocking_findings": blockers, "review_findings": review,
            "unavailable_evidence": unavailable,
            "review_max_age_seconds": RECOVERY_REVIEW_MAX_AGE_SECONDS,
            "read_skew_tolerance_seconds": RECOVERY_READ_SKEW_SECONDS,
            "restore_rehearsal": "not_performed", "rpo_verified": False, "rto_verified": False,
            "metadata_only": True}

def regional_idle_review(sections):
    """Regional candidates only. No resource IDs, ownership assumptions or deletions."""
    review = {"scope": "regional_account", "unassociated_ipv4": None,
              "unattached_volumes": None, "unattached_gib": None}
    ips = sections.get("elastic_ips_regional_account", {})
    if ips.get("status") == "observed":
        count = ips["values"].get("unassociated")
        if type(count) is int and count >= 0:
            review["unassociated_ipv4"] = count
    disks = sections.get("ebs_regional_account", {})
    if disks.get("status") == "observed":
        count = gib = 0
        for row in disks["values"]:
            if row["state"] not in ("available", "in-use", "creating", "deleting", "deleted", "error"):
                break
            if row["state"] != "available":
                continue
            if not row["gib"].isdigit() or int(row["gib"]) < 1 or row["count"] < 1:
                break
            count += row["count"]
            gib += int(row["gib"]) * row["count"]
        else:
            review.update(unattached_volumes=count, unattached_gib=gib)
    review["coverage"] = "partial" if None in review.values() else "observed"
    review["action"] = "verify ownership and recovery needs" if any(
        review[k] for k in ("unassociated_ipv4", "unattached_volumes")
    ) else ("resolve missing observations" if review["coverage"] == "partial" else "no idle IP or disk observed")
    return review

def instance_evidence(instance, environment_id, checked):
    """Report only comparisons and age, never tag values, addresses or identifiers."""
    tags = {t.get("Key"): t.get("Value") for t in instance.get("Tags", [])}
    name = tags.get("elasticbeanstalk:environment-name")
    identity = tags.get("elasticbeanstalk:environment-id")
    if environment_id and identity and identity == environment_id:
        relation = "production_id_match" if not name or name == ENVIRONMENT else "conflicting_tags"
    elif environment_id and identity:
        relation = "conflicting_tags" if name == ENVIRONMENT else "different_environment_id"
    elif name == ENVIRONMENT:
        relation = "production_name_only"
    elif name:
        relation = "different_environment_name"
    else:
        relation = "unverified"
    age = None
    raw = instance.get("LaunchTime")
    if isinstance(raw, str):
        try:
            launched = datetime.datetime.fromisoformat(raw.replace("Z", "+00:00"))
            if launched.tzinfo and launched <= checked:
                age = int((checked - launched).total_seconds() // 60)
        except (ValueError, TypeError, OverflowError):
            pass
    return {"environment_match": relation, "minutes_since_launch": age,
            "scaling_group_tag_present": bool(tags.get("aws:autoscaling:groupName"))}

def inventory(call=aws, checked=None):
    checked = checked if checked is not None else datetime.datetime.now(datetime.timezone.utc)
    identity, error = call("sts", "get-caller-identity")
    if error or not isinstance(identity, dict) or identity.get("Account") != ACCOUNT:
        raise RuntimeError("Refusing inventory: verified caller must match the Waithaka workload account.")

    sections = {}
    def read(label, service, operation, *args, project):
        data, error = call(service, operation, *args)
        if error:
            sections[label] = {"status": "unavailable", "reason": error}
            return None
        try:
            values = project(data)
            sections[label] = {"status": "observed", "values": values}
            return values
        except (TypeError, KeyError, ValueError, IndexError, AttributeError):
            sections[label] = {"status": "unavailable", "reason": "unexpected_response"}
            return None

    environment_ids = []
    def environment_summary(data):
        rows = [r for r in data["Environments"] if r.get("EnvironmentName") == ENVIRONMENT]
        if len(rows) == 1 and rows[0].get("EnvironmentId"):
            environment_ids.append(rows[0]["EnvironmentId"])
        return [{k:r.get(k) for k in ("Status","Health","HealthStatus","Tier")} for r in rows]
    read("environment", "elasticbeanstalk", "describe-environments",
         "--environment-names", ENVIRONMENT,
         project=environment_summary)
    # The VPC and RDS physical identifiers are obtained only from the exact
    # workload-owned stacks, never included in the evidence file.
    network, nerr = call("cloudformation", "describe-stacks", "--stack-name", NETWORK_STACK)
    vpc = None
    if not nerr:
        try:
            stack = network["Stacks"]
            if len(stack) == 1 and stack[0]["StackName"] == NETWORK_STACK:
                matches = [r["OutputValue"] for r in stack[0]["Outputs"] if r["OutputKey"] == "VpcId"]
                if len(matches) == 1 and re.fullmatch(r"vpc-[a-f0-9]+", matches[0]):
                    vpc = matches[0]
        except (TypeError, KeyError, ValueError):
            pass
    if vpc:
        def server_summary(data):
            rows = [i for r in data["Reservations"] for i in r["Instances"]]
            running = [i for i in rows if i["State"]["Name"] == "running"]
            details = [instance_evidence(i, environment_ids[0] if environment_ids else None, checked) for i in running]
            sessions = {tag.get("Value") for i in running for tag in i.get("Tags", [])
                        if tag.get("Key") == "aws:autoscaling:groupName" and tag.get("Value")}
            sections["running_server_evidence"] = {
                "status": "observed", "values": details, "distinct_tagged_scaling_groups": len(sessions),
                "utilization": "not_measured", "removal_authorized": False}
            return count_by([{"type": i.get("InstanceType"), "architecture": i.get("Architecture"),
                              "state": i["State"]["Name"], "tenancy": i.get("Placement", {}).get("Tenancy")}
                             for i in rows], ["type","architecture","state","tenancy"])
        read("ec2_vpc_instances", "ec2", "describe-instances", "--filters", "Name=vpc-id,Values="+vpc,
             "Name=instance-state-name,Values=pending,running,stopping,stopped,shutting-down",
             project=server_summary)
        read("nat_vpc", "ec2", "describe-nat-gateways", "--filter", "Name=vpc-id,Values="+vpc,
             project=lambda d: count_by([{"state": r.get("State"), "connectivity": r.get("ConnectivityType")}
                                        for r in d["NatGateways"] if r.get("State") != "deleted"], ["state","connectivity"]))
        read("load_balancers_v2_vpc", "elbv2", "describe-load-balancers",
             project=lambda d: count_by([{"type": r.get("Type"), "scheme": r.get("Scheme"), "state": r.get("State", {}).get("Code")}
                                        for r in d["LoadBalancers"] if r.get("VpcId") == vpc], ["type","scheme","state"]))
        read("classic_load_balancers_vpc", "elb", "describe-load-balancers",
             project=lambda d: count_by([{"type":"classic","scheme":r.get("Scheme")}
                                        for r in d["LoadBalancerDescriptions"] if r.get("VPCId") == vpc], ["type","scheme"]))
    else:
        for label in ("ec2_vpc_instances","nat_vpc","load_balancers_v2_vpc","classic_load_balancers_vpc"):
            sections[label]={"status":"unavailable","reason":nerr or "vpc_scope_not_confirmed"}

    db, derr = call("cloudformation","describe-stack-resource","--stack-name",DATA_STACK,"--logical-resource-id","Database")
    db_id = None
    if not derr:
        try:
            detail = db["StackResourceDetail"]
            candidate = detail["PhysicalResourceId"]
            if detail["LogicalResourceId"] == "Database" and detail["ResourceType"] == "AWS::RDS::DBInstance" and re.fullmatch(r"[a-zA-Z][a-zA-Z0-9-]{0,62}", candidate):
                db_id = candidate
        except (TypeError, KeyError, ValueError):
            pass
    if db_id:
        resource_id = None
        def project_db(data):
            nonlocal resource_id
            rows = [row for row in data["DBInstances"] if row.get("DBInstanceIdentifier") == db_id]
            if len(rows) != 1:
                raise ValueError("Expected exactly one workload database")
            row = rows[0]
            candidate = row.get("DbiResourceId")
            if isinstance(candidate,str) and re.fullmatch(r"db-[A-Z0-9]{5,64}",candidate):
                resource_id=candidate
            return [{k:row.get(k) for k in ("DBInstanceClass","DBInstanceStatus","Engine","EngineVersion",
                 "MultiAZ","AllocatedStorage","StorageType","Iops","BackupRetentionPeriod","PubliclyAccessible")}
                 | {"recovery": recovery_metadata(row, checked)}]
        rows = read("rds_data_stack", "rds", "describe-db-instances", "--db-instance-identifier", db_id,
                    project=project_db)
        if rows is not None:
            sections["database_recovery_point"] = rows[0]["recovery"]
            def bounded_read(label, operation, project, *extra):
                if resource_id is None:
                    sections[label]={"status":"unavailable","reason":"immutable_database_identity_unavailable"}
                    return
                data, error = call("rds", operation, "--dbi-resource-id", resource_id, *extra)
                if error:
                    sections[label] = {"status":"unavailable","reason":error}
                    return
                try:
                    sections[label] = project(data, resource_id, checked)
                except (TypeError, KeyError, ValueError, AttributeError, OverflowError):
                    sections[label] = {"status":"unavailable","reason":"unexpected_response"}
            bounded_read("database_restore_window","describe-db-instance-automated-backups",restore_window,"--page-size","100","--max-items","100")
            bounded_read("database_automated_snapshots","describe-db-snapshots",snapshot_metadata,"--snapshot-type","automated","--page-size","100","--max-items","100")
            bounded_read("database_manual_snapshots","describe-db-snapshots",snapshot_metadata,"--snapshot-type","manual","--page-size","100","--max-items","100")
            # Only a real provider-reported point is an observed recovery-point inventory.
            # Backup-disabled and unknown are different states, both need follow-up.
        else:
            sections["database_recovery_point"] = {"status":"unavailable","reason":"database_read_unavailable","recovery_rehearsal":"not_performed"}
    else:
        sections["rds_data_stack"]={"status":"unavailable","reason":derr or "database_scope_not_confirmed"}
        sections["database_recovery_point"]={"status":"unavailable","reason":"database_scope_not_confirmed","recovery_rehearsal":"not_performed"}

    for key in ("database_restore_window","database_automated_snapshots","database_manual_snapshots"):
        sections.setdefault(key, {"status":"unavailable","reason":"database_scope_or_read_unavailable"})

    # Regional account-level aggregates deliberately include retained/detached
    # volumes and addresses; they cannot establish which workload incurs a charge.
    read("ebs_regional_account","ec2","describe-volumes",
         project=lambda d: count_by([{"type":r.get("VolumeType"),"gib":r.get("Size"),"state":r.get("State")}
                                    for r in d["Volumes"]],["type","gib","state"]))
    read("elastic_ips_regional_account","ec2","describe-addresses",
         project=lambda d: {"associated":sum(bool(r.get("AssociationId")) for r in d["Addresses"]),
                             "unassociated":sum(not bool(r.get("AssociationId")) for r in d["Addresses"])})
    read("public_dns_domains","route53","list-hosted-zones",
         project=lambda d: {"matching_public_zones":sum(r.get("Name","").rstrip(".") in DOMAINS
                         and not r.get("Config",{}).get("PrivateZone") for r in d["HostedZones"])})
    read("cloudfront_domains","cloudfront","list-distributions",
         project=lambda d: count_by([{"enabled":r.get("Enabled"),"price_class":r.get("PriceClass"),"status":r.get("Status")}
                                    for r in (d["DistributionList"].get("Items") or [])
                                    if set(r.get("Aliases",{}).get("Items") or []) & DOMAINS],
                                    ["enabled","price_class","status"]))
    sections.setdefault("running_server_evidence", {"status":"unavailable","reason":"instance_inventory_unavailable"})
    return {"schema_version":1,"checked_at":checked.isoformat(),
            "account":ACCOUNT,"region":REGION,"target_monthly_usd":40,
            "sections":sections,"regional_idle_review":regional_idle_review(sections),"recovery_evidence":recovery_evidence_assessment(sections),"observations_complete":all(v["status"]=="observed" or (k in ("database_recovery_point","database_restore_window") and v["status"]=="reported") for k,v in sections.items()),
            "billing_actuals":"not_read","forecast":"not_read","cost_explorer_called":False,
            "mutations_performed":False,
            "limitations":["This is a point-in-time inventory, not actual billing.",
                           "Storage, usage, transfer, logs, backups, taxes, discounts, credits and payer charges are not reconciled.",
                           "An unavailable API is not a zero resource count.",
                           "LatestRestorableTime is provider-reported backup availability, not a tested restore, RPO commitment or recovery-time guarantee.",
                           "No topology change or reduction in safety/availability is authorized."]}

def self_test():
    commands=[]
    def mock(service,op,*args):
        commands.append((service,op))
        fixtures={
          ("sts","get-caller-identity"):{"Account":ACCOUNT},
          ("cloudformation","describe-stacks"):{"Stacks":[{"StackName":NETWORK_STACK,"Outputs":[{"OutputKey":"VpcId","OutputValue":"vpc-abcdef"}]}]},
          ("cloudformation","describe-stack-resource"):{"StackResourceDetail":{"LogicalResourceId":"Database","ResourceType":"AWS::RDS::DBInstance","PhysicalResourceId":"test-db"}},
          ("ec2","describe-instances"):{"Reservations":[{"Instances":[{"InstanceType":"t3.small","Architecture":"x86_64","State":{"Name":"running"},"Placement":{"Tenancy":"default"},"InstanceId":"i-private-fixture","Tags":[{"Key":"elasticbeanstalk:environment-id","Value":"e-private-fixture"},{"Key":"aws:autoscaling:groupName","Value":"private-fixture"}],"LaunchTime":"2026-12-06T09:00:00+03:00"}]}]},
          ("ec2","describe-nat-gateways"):{"NatGateways":[{"State":"available","ConnectivityType":"public","NatGatewayId":"nat-private-fixture"},{"State":"deleted"}]},
          ("ec2","describe-volumes"):{"Volumes":[{"VolumeType":"gp3","Size":20,"State":"available","VolumeId":"vol-private-fixture"}]},
          ("ec2","describe-addresses"):{"Addresses":[{"AssociationId":"eipassoc-private-fixture"},{"PublicIp":"192.0.2.1"}]},
          ("rds","describe-db-instances"):{"DBInstances":[{"DBInstanceIdentifier":"test-db","DbiResourceId":"db-TEST123456","DBInstanceClass":"db.t4g.small","MultiAZ":False,"AllocatedStorage":20,"BackupRetentionPeriod":14,"LatestRestorableTime":"2026-12-06T07:55:00Z","StorageEncrypted":True,"DeletionProtection":True,"Endpoint":{"Address":"private-fixture"}}]},
          ("rds","describe-db-instance-automated-backups"):{"DBInstanceAutomatedBackups":[{"DBInstanceIdentifier":"test-db","RestoreWindow":{"EarliestTime":"2026-11-30T08:00:00Z","LatestTime":"2026-12-06T07:55:00Z"},"DbiResourceId":"db-TEST123456"}]},
          ("rds","describe-db-snapshots"):{"DBSnapshots":[{"DBInstanceIdentifier":"test-db","DbiResourceId":"db-TEST123456","Status":"available","Encrypted":True,"SnapshotCreateTime":"2026-12-05T08:00:00Z","DBSnapshotIdentifier":"private-fixture"},{"DBInstanceIdentifier":"test-db","DbiResourceId":"db-OTHER123456","Status":"available","Encrypted":False,"SnapshotCreateTime":"2026-12-06T07:00:00Z"}]},
          ("elasticbeanstalk","describe-environments"):{"Environments":[{"EnvironmentName":ENVIRONMENT,"EnvironmentId":"e-private-fixture","Status":"Ready","Health":"Green"}]},
          ("elbv2","describe-load-balancers"):{"LoadBalancers":[{"VpcId":"vpc-abcdef","Type":"application","Scheme":"internet-facing","State":{"Code":"active"}},{"VpcId":"vpc-other","Type":"network"}]},
          ("elb","describe-load-balancers"):{"LoadBalancerDescriptions":[]},
          ("route53","list-hosted-zones"):{"HostedZones":[{"Name":"waithakandegwa.com.","Config":{"PrivateZone":False}}]},
          ("cloudfront","list-distributions"):{"DistributionList":{"Items":[]}},
        }
        if (service,op)==("cloudfront","list-distributions"): return None,"AccessDenied"
        return fixtures[(service,op)],None
    clock=datetime.datetime(2026,12,6,8,0,tzinfo=datetime.timezone.utc)
    result=inventory(mock,checked=clock)
    evidence=result["sections"]["running_server_evidence"]
    assert evidence["values"]==[{"environment_match":"production_id_match","minutes_since_launch":120,"scaling_group_tag_present":True}]
    assert evidence["distinct_tagged_scaling_groups"]==1
    assert instance_evidence({},None,clock)["environment_match"]=="unverified"
    for raw in ("tomorrow","2026-12-06T08:01:00Z","2026-12-06T07:00:00"):
        assert instance_evidence({"LaunchTime":raw},None,clock)["minutes_since_launch"] is None
    sample_tags=[{"Key":"elasticbeanstalk:environment-name","Value":ENVIRONMENT}]
    assert instance_evidence({"Tags":sample_tags},None,clock)["environment_match"]=="production_name_only"
    sample_tags.append({"Key":"elasticbeanstalk:environment-id","Value":"other"})
    assert instance_evidence({"Tags":sample_tags},"exact",clock)["environment_match"]=="conflicting_tags"
    review=result["regional_idle_review"]
    assert (review["unattached_gib"],review["unattached_volumes"],review["unassociated_ipv4"])==(20,1,1)
    assert review["coverage"]=="observed"
    assert regional_idle_review({})["unassociated_ipv4"] is None
    assert regional_idle_review({})["coverage"]=="partial"
    disk_sample={"ebs_regional_account":{"status":"observed","values":[
        {"state":"available","gib":"8","count":3},{"state":"in-use","gib":"50","count":2}]}}
    assert regional_idle_review(disk_sample)["unattached_gib"]==24
    disk_sample["ebs_regional_account"]["values"][0]["gib"]="None"
    assert regional_idle_review(disk_sample)["unattached_gib"] is None
    recovery=result["sections"]["database_recovery_point"]
    assert recovery["status"]=="reported" and recovery["backup_retention_days"]==14
    assert recovery["reported_recovery_point_age_seconds"]==300 and recovery["recovery_rehearsal"]=="not_performed"
    assert recovery["encrypted"] is True and recovery["deletion_protection"] is True
    assert result["sections"]["database_restore_window"]["latest_age_seconds"]==300
    assert result["sections"]["database_restore_window"]["restore_tested"] is False
    assert result["sections"]["database_automated_snapshots"]["available_count"]==1
    assert result["sections"]["database_manual_snapshots"]["latest_available_age_seconds"]==86400
    assessment=result["recovery_evidence"]
    assert assessment["status"]=="metadata_consistent" and not assessment["blocking_findings"]
    assert assessment["metadata_only"] and assessment["restore_rehearsal"]=="not_performed"
    assert not assessment["rpo_verified"] and not assessment["rto_verified"]
    evidence=result["sections"]
    def assessment_with(section, **changes):
        return recovery_evidence_assessment(dict(evidence, **{section: dict(evidence[section], **changes)}))
    stale=assessment_with("database_recovery_point",reported_recovery_point_age_seconds=86401)
    assert stale["status"]=="blocked" and "recovery_point_older_than_review_threshold" in stale["blocking_findings"]
    disabled=assessment_with("database_recovery_point",status="disabled",backup_retention_days=0)
    assert disabled["status"]=="blocked" and "automated_backups_disabled" in disabled["blocking_findings"]
    assert assessment_with("database_recovery_point",encrypted=False)["status"]=="blocked"
    assert "database_encryption_unconfirmed" in assessment_with("database_recovery_point",encrypted=None)["unavailable_evidence"]
    assert "database_deletion_protection_disabled" in assessment_with("database_recovery_point",deletion_protection=False)["review_findings"]
    skew=assessment_with("database_restore_window",latest_age_seconds=1201)
    assert skew["status"]=="review_required" and "independent_recovery_points_disagree" in skew["review_findings"]
    missing=assessment_with("database_restore_window",status="unavailable")
    assert missing["status"]=="review_required" and "restore_window_unavailable" in missing["unavailable_evidence"]
    absent=assessment_with("database_manual_snapshots",snapshot_count=0,available_count=0,latest_available_age_seconds=None)
    assert absent["status"]=="review_required" and not absent["blocking_findings"]
    assert "manual_snapshots_inventory_unavailable" in assessment_with("database_manual_snapshots",available_count=True)["unavailable_evidence"]
    assert "automated_snapshots_older_than_review_threshold" in assessment_with("database_automated_snapshots",latest_available_age_seconds=90000)["review_findings"]

    # No extra calls or snapshot identifiers are needed to assess available copies.
    sample={"DbiResourceId":"db-TEST123456","Status":"available","SnapshotCreateTime":"2026-12-06T07:30:00Z"}
    for flag, status in [(True,"metadata_consistent"),(False,"blocked"),(None,"review_required"),("true","review_required")]:
        record=snapshot_metadata({"DBSnapshots":[dict(sample,Encrypted=flag),dict(sample,Status="creating",Encrypted=False)]},"db-TEST123456",clock)
        assert record["available_count"]==1 and record["snapshot_count"]==2
        for source in ("database_automated_snapshots","database_manual_snapshots"):
            measured=assessment_with(source,**record)
            assert measured["status"]==status
            assert not measured["rpo_verified"] and not measured["rto_verified"]
    for malformed in ({},dict(sample,Status=None),dict(sample,DbiResourceId=" ")):
        assert snapshot_metadata({"DBSnapshots":[sample,malformed]},"db-TEST123456",clock)["status"]=="unavailable"
    assert restore_window({"DBInstanceAutomatedBackups":[{}]},"db-TEST123456",clock)["reason"]=="backup_identity_unconfirmed"
    def denied(service,op,*args):
        if op in ("describe-db-instance-automated-backups","describe-db-snapshots"):
            return None,"AccessDenied"
        return mock(service,op,*args)
    restricted=inventory(denied,checked=clock)
    assert restricted["recovery_evidence"]["status"]=="review_required"
    for section in ("database_restore_window","database_automated_snapshots","database_manual_snapshots"):
        assert restricted["sections"][section]=={"status":"unavailable","reason":"AccessDenied"}

    assert snapshot_metadata({"DBSnapshots":[],"Marker":"private-fixture"},"db-TEST123456",clock)["status"]=="unavailable"
    assert snapshot_metadata({"DBSnapshots":[],"NextToken":"private-fixture"},"db-TEST123456",clock)["status"]=="unavailable"
    assert snapshot_metadata({"DBSnapshots":[]},"db-TEST123456",clock)["available_count"]==0
    assert restore_window({"DBInstanceAutomatedBackups":[]},"db-TEST123456",clock)["status"]=="unavailable"
    assert recovery_metadata({"BackupRetentionPeriod":0},clock)["status"]=="disabled"
    assert recovery_metadata({"BackupRetentionPeriod":14},clock)["status"]=="unavailable"
    for invalid in ("2026-12-06T09:00:00Z","2026-12-06T07:55:00","bad"):
        assert recovery_metadata({"BackupRetentionPeriod":14,"LatestRestorableTime":invalid},clock)["reported_recovery_point_age_seconds"] is None
    assert recovery_metadata({"BackupRetentionPeriod":True},clock)["status"]=="unavailable"
    assert recovery_metadata({"BackupRetentionPeriod":14,"LatestRestorableTime":"2026-12-06T10:55:00+03:00"},clock)["reported_recovery_point_age_seconds"]==300
    assert result["sections"]["nat_vpc"]["values"][0]["count"]==1
    assert result["sections"]["load_balancers_v2_vpc"]["values"][0]["count"]==1
    assert result["sections"]["cloudfront_domains"]=={"status":"unavailable","reason":"AccessDenied"}
    assert result["sections"]["elastic_ips_regional_account"]["values"]=={"associated":1,"unassociated":1}
    assert not result["observations_complete"] and not result["mutations_performed"]
    assert set(commands)<=ALLOWED and "private-fixture" not in json.dumps(result) and "db-TEST123456" not in json.dumps(result)
    workflow=(Path(__file__).resolve().parents[2]/".github"/"workflows"/"hosting-cost-review.yml").read_text()
    assert "cron: '15 3 * * 1'" in workflow
    assert "elasticbeanstalk:DescribeEnvironments" in workflow and "rds:DescribeDBSnapshots" in workflow
    for forbidden in ("route53:ChangeResourceRecordSets","rds:RestoreDBInstanceFromDBSnapshot","rds:ModifyDBInstance","budgets:ModifyBudget","ce:GetCostAndUsage","ec2:RunInstances"):
        assert forbidden not in workflow
    assert "Read existing personal workload topology only" in workflow
    try:
        inventory(lambda *a:({"Account":"000000000000"},None))
    except RuntimeError:
        pass
    else:
        raise AssertionError("Wrong account must fail closed.")
    print("PASS: exact account gate, scoped topology, bounded dimensions, actual recovery-point metadata, denied reads remain unavailable, no mutation or billed API.")

if __name__=="__main__":
    import sys
    if sys.argv[1:]==["--self-test"]:
        self_test()
    elif len(sys.argv)==1:
        report=inventory()
        path=Path(os.environ["HOSTING_INVENTORY_OUT"])
        path.parent.mkdir(parents=True,exist_ok=True)
        path.write_text(json.dumps(report,indent=2)+"\n",encoding="utf-8")
        print(json.dumps(report,indent=2))
    else:
        raise SystemExit("Unsupported argument.")
