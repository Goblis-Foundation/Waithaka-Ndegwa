#!/usr/bin/env python3
"""Review exact contextual photo candidates without publication or assignment."""
import importlib.util
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("photo_review",ROOT/"bin/review-aurora-each-photos.py")
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
m.CANDIDATES=[
 {"id":"lithuanian-folk-dance-context","file":"Lithuanian folk dances 02.jpg","opportunity":"choreomundus-erasmus-mundus-scholarships-2027","width":1620,"height":1080},
 {"id":"vmu-central-building","file":"VDU centras.JPG","opportunity":"choreomundus-erasmus-mundus-scholarships-2027","width":4514,"height":2917},
]
if __name__=="__main__":m.main()
