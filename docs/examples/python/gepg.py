"""Public v3 raw-fragment signing profile. Confirm wire bytes in UAT."""
import base64
import hashlib
import os
import re
import sqlite3
import xml.etree.ElementTree as ET
from pathlib import Path
from urllib.parse import urlsplit

import requests
from cryptography import x509
from cryptography.exceptions import InvalidSignature
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import padding, rsa

LIMIT = 1024 * 1024
ACKS = {
    "gepgBillSubResp": ("gepgBillSubRespAck", "TrxStsCode"),
    "gepgPmtSpInfo": ("gepgPmtSpInfoAck", "TrxStsCode"),
    "gepgSpReconcResp": ("gepgSpReconcRespAck", "ReconcStsCode"),
}
ENVELOPE = re.compile(
    rb"<Gepg>\s*(<([A-Za-z][A-Za-z0-9]*)>.*?</\2>)\s*"
    rb"<gepgSignature>([A-Za-z0-9+/=\s]+)</gepgSignature>\s*</Gepg>",
    re.DOTALL,
)
DECLARATION = re.compile(rb"^<\?xml version=['\"]1\.0['\"](?: encoding=['\"]UTF-8['\"])?"
                         rb"(?: standalone=['\"](?:yes|no)['\"])?\?>\s*")


def algorithm():
    return {"sha1": hashes.SHA1, "sha256": hashes.SHA256}[
        os.environ["GEPG_SIGNATURE_HASH"]
    ]()


def sign(fragment: bytes, key_path: str) -> bytes:
    fragment = fragment.strip()
    parse(fragment)
    key = serialization.load_pem_private_key(Path(key_path).read_bytes(), password=None)
    if not isinstance(key, rsa.RSAPrivateKey):
        raise ValueError("An RSA private key is required")
    signature = key.sign(fragment, padding.PKCS1v15(), algorithm())
    return b"<Gepg>" + fragment + b"<gepgSignature>" + base64.b64encode(signature) + b"</gepgSignature></Gepg>"


def parse(xml: bytes):
    if not xml or len(xml) > LIMIT or b"\0" in xml or b"<!" in xml or b"<?" in xml:
        raise ValueError("Unsupported XML")
    return ET.fromstring(xml.decode("utf-8"))


def verify(xml: bytes, certificate_path: str):
    if len(xml) > LIMIT:
        raise ValueError("Oversized XML envelope")
    xml = DECLARATION.sub(b"", xml.strip(), count=1)
    envelope = parse(xml)
    match = ENVELOPE.fullmatch(xml)
    if not match or [item.tag for item in envelope] != [match[2].decode(), "gepgSignature"]:
        raise ValueError("Unexpected signed envelope")
    fragment = match[1]
    signature = base64.b64decode(re.sub(rb"\s+", b"", match[3]), validate=True)
    public = x509.load_pem_x509_certificate(Path(certificate_path).read_bytes()).public_key()
    if not isinstance(public, rsa.RSAPublicKey):
        raise ValueError("An RSA certificate is required")
    try:
        public.verify(signature, fragment, padding.PKCS1v15(), algorithm())
    except InvalidSignature as exc:
        raise ValueError("Invalid GePG signature") from exc
    return parse(fragment), fragment


def required(message, path):
    nodes = message.findall(path)
    if len(nodes) != 1 or len(nodes[0]) or not (nodes[0].text or "").strip():
        raise ValueError(f"Expected exactly one {path}")
    return nodes[0].text.strip()


def handle_callback(raw, expected_type, store):
    message, fragment = verify(raw, os.environ["GEPG_VERIFY_CERT"])
    if message.tag != expected_type:
        raise ValueError("Unexpected callback message")
    if expected_type == "gepgPmtSpInfo":
        provider = required(message, "PymtTrxInf/SpCode")
        if provider != os.environ["GEPG_SP_CODE"]:
            raise ValueError("Unexpected service provider")
        reference = provider + "|" + required(message, "PymtTrxInf/TrxId")
    elif expected_type == "gepgBillSubResp":
        reference = required(message, "BillTrxInf/BillId")
    else:
        provider = required(message, "ReconcBatchInfo/SpCode")
        if provider != os.environ["GEPG_SP_CODE"]:
            raise ValueError("Unexpected service provider")
        reference = required(message, "ReconcBatchInfo/SpReconcReqId")
    ack_tag, status_tag = ACKS[expected_type]
    ack = sign(f"<{ack_tag}><{status_tag}>7101</{status_tag}></{ack_tag}>".encode(),
               os.environ["GEPG_SIGN_KEY"])
    digest = hashlib.sha256(fragment).hexdigest()
    if not store(expected_type, reference, digest, fragment.decode("utf-8")):
        raise ValueError("Conflicting callback for the same reference")
    return ack


def sqlite_store(db_path):
    def store(kind, reference, digest, payload):
        with sqlite3.connect(db_path) as db:
            db.execute("""CREATE TABLE IF NOT EXISTS gepg_inbox (
                kind TEXT NOT NULL, reference TEXT NOT NULL, digest TEXT NOT NULL,
                payload TEXT NOT NULL, PRIMARY KEY (kind, reference))""")
            db.execute("INSERT INTO gepg_inbox VALUES (?, ?, ?, ?) ON CONFLICT DO NOTHING",
                       (kind, reference, digest, payload))
            row = db.execute("SELECT digest FROM gepg_inbox WHERE kind=? AND reference=?",
                             (kind, reference)).fetchone()
        return row[0] == digest
    return store


def submit_bill(fragment):
    url = os.environ["GEPG_BILL_URL"]
    if urlsplit(url).scheme != "https":
        raise ValueError("This HTTPS transport sample requires an approved HTTPS URL")
    if parse(fragment).tag != "gepgBillSubReq":
        raise ValueError("Expected a bill submission")
    body = sign(fragment, os.environ["GEPG_SIGN_KEY"])
    headers = {"Content-Type": "application/xml", "Gepg-Com": os.environ["GEPG_COM"],
               "Gepg-Code": os.environ["GEPG_CODE"]}
    with requests.post(url, data=body, headers=headers, timeout=(5, 15),
                       allow_redirects=False, stream=True) as response:
        if not 200 <= response.status_code < 300:
            raise requests.HTTPError(f"Unexpected HTTP status {response.status_code}")
        result = bytearray()
        for chunk in response.iter_content(chunk_size=8192):
            result.extend(chunk)
            if len(result) > LIMIT:
                raise ValueError("Oversized acknowledgement")
    if os.environ["GEPG_BILL_ACK"] == "signed":
        ack, _ = verify(bytes(result), os.environ["GEPG_VERIFY_CERT"])
    elif os.environ["GEPG_BILL_ACK"] == "plain":
        ack = parse(DECLARATION.sub(b"", bytes(result).strip(), count=1))
    else:
        raise ValueError("Select the approved signed or plain acknowledgement mode")
    if ack.tag != "gepgBillSubReqAck":
        raise ValueError("Unexpected acknowledgement")
    return required(ack, "TrxStsCode")
