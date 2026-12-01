import os
from pathlib import Path

from gepg import handle_callback, sign, sqlite_store, submit_bill
import argparse

parser = argparse.ArgumentParser(description="Sign XML, verify a local callback or submit a UAT bill")
parser.add_argument("action", choices=("sign", "callback", "submit"))
parser.add_argument("xml", type=Path)
parser.add_argument("--type", default="gepgPmtSpInfo")
args = parser.parse_args()
raw = args.xml.read_bytes()

if args.action == "sign":
    print(sign(raw, os.environ["GEPG_SIGN_KEY"]).decode())
elif args.action == "callback":
    print(handle_callback(raw, args.type, sqlite_store(os.environ["GEPG_INBOX_DB"])).decode())
else:
    print("GePG request acknowledgement status:", submit_bill(raw))
