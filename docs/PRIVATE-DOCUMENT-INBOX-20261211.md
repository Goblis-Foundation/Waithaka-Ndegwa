# Retained private document inbox — 11 December 2026

This candidate advances the executive operating-system roadmap and issue #393. It extends the existing planner and meeting workbench rather than introducing another subscription, database or external automation product.

## Implemented
- Owner-private inbox, organisation classification, upload/camera/paste, original name/title, immutable content hash and retained original.
- Limits: 4 MB per original, 200 KB bounded local text extraction, 200 retained records and 100 MB per owner. PDF/PNG/JPEG format checking, bounded native DOCX/XLSX/PPTX, TXT/CSV/ICS; macro/unsafe Office packages and oversized sources rejected. Original downloads are attachment-only, authenticated, no-store and verified by SHA-256. No public URLs or provider upload on save.
- Original objects use the existing private storage prefix `release-proofs/executive-documents/`, within the already scoped private bucket policy; local development uses the corresponding protected storage directory. S3 server-side AES256 and private no-store metadata. Owner/source state uses the existing encrypted communication store. Private retrieval verifies size and digest.
- Separate OpenAI or Gemini consent per interpretation, bounded locally extracted text where possible, explicit source warnings, editable AI/manual draft and version-specific review. Model output is data, never executable instructions.
- Reviewed interpretation handoff into the existing notes and meeting workbench, with source ID/hash, owner and entity classification. Idempotent opening does not overwrite existing notes.
- Retained-source programme preparation using existing native parser or explicitly selected AI provider, existing editable review, frozen entity/source, selected local activity import and durable completion receipt. Source and import remain linked; no calendar invitations, mail or provider writes. Archived sources invalidate active previews and retain originals; restore permits new preview only where no completed import exists.
- Dashboard, portfolio and workspace navigation entry points; synthetic database and guarded loopback HTTP acceptance.

## Remaining gates
- Actual production S3 upload/download integrity and access checks with an approved non-sensitive fixture, actual mobile camera, and provider interpretation on authorised material are separate acceptance steps. This candidate does not modify IAM, lifecycle policies, user credentials, institutional data, calendars or mailboxes.
- Retention/deletion and orphan-object reconciliation require a scoped policy and storage capability; archive is visibility, not erasure. Object storage capacity and cost monitoring must be reconciled. No automatic deletion.
- Asynchronous processing, larger document segmentation, page-level independent OCR evidence, persistent extracted-text search, relationship/contract/grant-specific structured registers and cross-entity source grants remain open. AI reports are not independently verified and visual page references require checking.
- The programme preview is a single reviewed selection per retained original and entity; a durable receipt prevents repeat imports. Unselected entries are not automatically scheduled. A user may create additional entries manually. The individual private Google Calendar handoff is a separate candidate (#398); batch and two-way calendar synchronization remain open.

No historical outstanding workstream is closed by this candidate.


## Reviewed document to project handoff (12 December 2026)

A reviewed, non-archived source may create one private project after explicit confirmation. The owner supplies the title, objective and any target date or responsibility. The project uses the retained document's organisation and the workspace timezone, never a submitted alternate organisation. A deterministic project identity, source lock and project writer lock prevent duplicate creation; repeat requests reopen the existing project without changing its milestones. The encrypted project record retains the original document ID, reviewed revision, original file digest and interpretation digest, not the report text itself. The project links back to the original private source and distinguishes matching, changed, archived and unavailable references. No external action or automatic milestone creation is performed. Existing document, note, programme and project records remain independent. Real provider and device acceptance remains separate.
