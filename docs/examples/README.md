# GePG source examples

Read the [integration guide](../index.html) for the public v3 profile, reference links and onboarding steps. These examples process one bill result or payment per callback and one complete reconciliation response per request ID. The inbox records verified deliveries. An application worker must still validate identifiers against local bills, apply business rules, update the ledger idempotently and reconcile bank settlement.

## Run locally

Requires Python 3.10+ and OpenSSL for the local demo. PHP 8.2+ uses SimpleXML, OpenSSL, cURL and PDO SQLite. Run the following from the repository root in a POSIX shell. On Windows, use Git Bash or WSL.

```sh
cd docs/examples
python -m venv .venv
. .venv/bin/activate
pip install -r python/requirements.txt
demo_dir=$(mktemp -d)
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=GePG-local-demo \
  -keyout "$demo_dir/key.pem" -out "$demo_dir/cert.pem"
export GEPG_SIGN_KEY="$demo_dir/key.pem"
export GEPG_VERIFY_CERT="$demo_dir/cert.pem"
export GEPG_INBOX_DB="$demo_dir/inbox.sqlite3"
export GEPG_SIGNATURE_HASH=sha256
export GEPG_SP_CODE=DEMO
python python/demo.py sign xml/payment.xml > "$demo_dir/payment.xml"
python python/demo.py callback "$demo_dir/payment.xml"
php php/demo.php callback "$demo_dir/payment.xml"
```

The same throwaway identity plays both sides locally. Run the callback twice to see the same ACK and one inbox record. The local SHA-256 setting demonstrates the workflow. Public v3 documents RSA with SHA-1, and the receiving profile in UAT determines the required algorithm, signed bytes, ACK formats and callback tags. Python's cryptography backend may disallow SHA-1 signing on some platforms. Use the approved runtime and provider for your UAT profile and test with GePG's supplied vectors.

Sign a synthetic bill with `python python/demo.py sign xml/bill.xml` or `php php/demo.php sign xml/bill.xml`. For an approved UAT submission only, replace the fixture identifiers, dates and amounts with assigned values, configure every setting shown in [.env.example](.env.example), and run the same command with `submit` in place of `sign`. Save the bill ID before transmission and treat the returned status as a receipt. A transport timeout is indeterminate. Check the original bill and callback before an approved replay. The runnable transmitters expect HTTPS and do not provide public GePG hosts.

## Laravel

1. Place `php/Gepg.php` in `app/Services/Gepg.php`.
2. Copy `laravel/GepgController.php` into `app/Http/Controllers/` and `laravel/gepg.php` to `config/gepg.php`. Set the environment values before caching configuration.
3. Save `laravel/create_gepg_inbox.php` as a timestamped migration and run `php artisan migrate`. Use a case-sensitive collation for identifier columns where necessary.
4. Add the three routes to a stateless API route file registered in your app. Register the actual routes, including any API prefix, with GePG. Keep browser CSRF protection enabled.
5. Call `app(\App\Http\Controllers\GepgController::class)->submit($billXml)` from your authenticated billing job or command after storing the bill ID. Set a reverse-proxy body limit and consume the verified inbox in a worker.

## Django

1. Run `pip install -r django/requirements.txt` from this folder. Create an app named `gepg_callbacks` in an existing Django 5.2 project and add it to `INSTALLED_APPS`.
2. Copy `django/models.py`, `django/views.py`, `django/urls.py` and `python/gepg.py` to that app. Run `python manage.py makemigrations gepg_callbacks` and `python manage.py migrate`.
3. Include `path("", include("gepg_callbacks.urls"))` in the project URLs. Register the actual callback URLs and configure `DATA_UPLOAD_MAX_MEMORY_SIZE = 1048576` plus a reverse-proxy body limit.
4. Export the environment values in the web and worker processes. Call `gepg_callbacks.gepg.submit_bill(bill_xml_bytes)` from an authenticated billing task. The machine-to-machine views verify the signature before committing to the database.

## Callback and operations notes

- The signature is checked against the configured certificate. Obtain the actual certificate through onboarding and validate its fingerprint and rotation schedule. Keep test and live keys separate.
- A success ACK confirms the message made it to the inbox. Each sample computes the ACK and returns it only after the inbox write commits. An identical delivery receives the same ACK and a differing delivery under the same key is rejected for investigation.
- The inbox contains payment payloads. Control access and retention, encrypt storage as required, prevent request-body logging, and keep it outside public web paths.
- The sample signature profile accepts UTF-8 fragments with simple unqualified root elements. It rejects declarations inside fragments, DTDs, comments and CDATA. Obtain signed UAT examples to adapt canonicalization and transport handling when your approved profile differs.
