#!/usr/bin/env python3
"""GaragePro backup-restore wegwerp-test (audit 2026-12-19, fase 7).

Bouwt een volledig aparte stack (eigen compose-project, container-
namen, volumes en poort), maakt herkenbare data, exporteert een
JSON-backup (step-up) en een mysqldump (automation/backup),
vernietigt de stack inclusief volumes en bewijst daarna:

1. JSON-restore op een lege stack (incl. negatieve checksum-test).
   Users zitten bewust NIET in de JSON-backup: de admin komt terug
   via de seed/init van de nieuwe stack, extra gebruikers en
   wachtwoordwijzigingen niet.
2. Mysqldump-restore op een lege stack als volledige DR
   (inclusief users).

Ruimt altijd alles op (down -v + tempbestanden). Raakt dev/demo
niet aan. Geen geheimen in de uitvoer.

Gebruik: python3 tools/backup_restore_test.py [--port 8110]
"""
import argparse
import json
import secrets
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
PROJECT = "gp-restore-test"
RESULTS = []


def step(name, ok, detail=""):
    RESULTS.append((name, ok))
    print(f"{'PASS' if ok else 'FAIL'}  {name}" + (f" — {detail}" if detail else ""), flush=True)
    if not ok:
        raise SystemExit(f"Gestopt bij: {name} {detail}")


def run(cmd, **kw):
    return subprocess.run(cmd, cwd=ROOT, capture_output=True, text=True, **kw)


class Api:
    def __init__(self, port):
        self.base = f"http://127.0.0.1:{port}/api/v1"
        self.token = None

    def call(self, method, path, body=None, auth=True):
        req = urllib.request.Request(self.base + path, method=method)
        data = None
        if body is not None:
            data = json.dumps(body).encode()
            req.add_header("Content-Type", "application/json")
        if auth and self.token:
            req.add_header("Authorization", f"Bearer {self.token}")
        try:
            with urllib.request.urlopen(req, data=data, timeout=60) as r:
                return r.status, json.loads(r.read() or b"{}")
        except urllib.error.HTTPError as e:
            try:
                return e.code, json.loads(e.read() or b"{}")
            except Exception:
                return e.code, {}

    def data(self, method, path, body=None, auth=True):
        status, payload = self.call(method, path, body, auth)
        return status, payload.get("data", payload), payload


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--port", type=int, default=8110)
    args = ap.parse_args()
    port = args.port
    marker = "RESTORE" + secrets.token_hex(3).upper()
    db_pass = secrets.token_urlsafe(24)
    root_pass = secrets.token_urlsafe(24)
    extra_email = f"{marker.lower()}@example.be"
    extra_pass = "RestoreTest!" + secrets.token_hex(4)

    tmp = Path(tempfile.mkdtemp(prefix="gp-restore-"))
    override = tmp / "override.yml"
    override.write_text(f"""services:
  db:
    container_name: gp-restore-db
    environment:
      MYSQL_ROOT_PASSWORD: "{root_pass}"
      MYSQL_DATABASE: garagepro
      MYSQL_USER: garagepro_user
      MYSQL_PASSWORD: "{db_pass}"
  app:
    container_name: gp-restore-app
    ports: !override
      - "127.0.0.1:{port}:80"
    environment:
      APP_ENV: development
      DEMO_MODE: "false"
      DB_HOST: db
      DB_PORT: "3306"
      DB_NAME: garagepro
      DB_USER: garagepro_user
      DB_PASSWORD: "{db_pass}"
      JWT_SECRET: "{secrets.token_urlsafe(48)}"
      ENCRYPTION_KEY: "{secrets.token_urlsafe(32)}"
      CRON_SECRET: "{secrets.token_urlsafe(32)}"
      WEBHOOK_SECRET: "{secrets.token_urlsafe(32)}"
      CORS_ALLOWED_ORIGINS: "http://localhost:{port}"
      APP_URL: "http://localhost:{port}"
      FRONTEND_URL: "http://localhost:{port}"
      API_BASE_URL: "http://localhost:{port}/api/v1"
""")
    compose = ["docker", "compose", "-p", PROJECT,
               "-f", "docker-compose.yml", "-f", str(override)]
    api = Api(port)

    def up():
        r = run(compose + ["up", "-d", "--build"])
        if r.returncode != 0:
            print(r.stdout[-2000:], r.stderr[-2000:])
        step("stack start", r.returncode == 0)
        for _ in range(60):
            try:
                status, payload = api.call("GET", "/health/ping", auth=False)
                if status == 200:
                    return payload
            except Exception:
                pass
            time.sleep(3)
        step("health ping", False, "timeout")

    def down():
        run(compose + ["down", "-v", "--remove-orphans"])

    def login(email, password):
        status, data, _ = api.data("POST", "/auth/login",
                                   {"email": email, "password": password}, auth=False)
        return status, (data or {}).get("token")

    def find_marker_customer():
        status, data, _ = api.data("GET", f"/customers?search={marker}&limit=50")
        items = data if isinstance(data, list) else (data or {}).get("items", [])
        return [c for c in items if marker in json.dumps(c)]

    try:
        # ── Fase A: stack + herkenbare data + beide backups ──────
        ping = up()
        step("fase A health ping", True, json.dumps(ping.get("data", ping))[:160])
        status, token = login("admin@garagepro.local", "demo1234")
        step("seed-admin login", status == 200 and bool(token), f"HTTP {status}")
        api.token = token

        status, cust, payload = api.data("POST", "/customers", {
            "type": "zakelijk", "name": f"{marker} Testbedrijf BV",
            "company_name": f"{marker} Testbedrijf BV",
            "email": f"{marker.lower()}-klant@example.be",
            "city": "Gent", "postal_code": "9000", "country": "België",
            "notes": f"{marker} backup-restore test", "gdpr_consent": 1,
        })
        customer_id = int((cust or {}).get("id") or 0)
        step("marker-klant aangemaakt", status in (200, 201) and customer_id > 0,
             f"HTTP {status} id={customer_id}")

        status, veh, payload = api.data("POST", "/vehicles", {
            "customer_id": customer_id, "license_plate": "1-" + marker[:3] + "-001",
            "make": "RestoreTest", "model": marker, "year": 2022,
            "fuel_type": "diesel", "mileage": 123456,
        })
        vehicle_id = int((veh or {}).get("id") or 0)
        step("marker-voertuig aangemaakt", status in (200, 201) and vehicle_id > 0,
             f"HTTP {status} id={vehicle_id}")

        status, inv, payload = api.data("POST", "/invoices", {
            "customer_id": customer_id, "subtotal": 100, "vat_amount": 21,
            "notes": f"{marker} restore-factuur",
        })
        invoice_id = int((inv or {}).get("id") or 0)
        invoice_number = (inv or {}).get("invoice_number") or (inv or {}).get("number")
        step("marker-factuur aangemaakt", status in (200, 201) and invoice_id > 0,
             f"HTTP {status} id={invoice_id} nummer={invoice_number}")

        status, usr, payload = api.data("POST", "/users", {
            "name": f"{marker} Extra Admin", "email": extra_email,
            "password": extra_pass, "role": "admin",
        })
        step("extra gebruiker aangemaakt", status in (200, 201), f"HTTP {status}")
        status, extra_token = login(extra_email, extra_pass)
        step("extra gebruiker kan inloggen (vóór backup)",
             status == 200 and bool(extra_token), f"HTTP {status}")

        status, backup, payload = api.data("POST", "/backup",
                                           {"current_password": "demo1234"})
        step("JSON-backup export (step-up)", status == 200 and bool((backup or {}).get("checksum")),
             f"HTTP {status} versie={(backup or {}).get('version')}")
        counts = backup["row_counts"]
        step("JSON-backup bevat marker-data",
             any(marker in json.dumps(r) for r in backup["tables"]["customers"])
             and any(marker in json.dumps(r) for r in backup["tables"]["invoices"]),
             f"customers={counts.get('customers')} vehicles={counts.get('vehicles')} "
             f"invoices={counts.get('invoices')}")
        step("JSON-backup sluit users bewust uit",
             "users" not in backup["tables"], "users niet in tables")

        status, auto, payload = api.data("POST", "/automation/backup", {})
        step("mysqldump via automation/backup", status == 200, f"HTTP {status} {str(auto)[:120]}")
        # Bestandsnaam uit de backups-map van de container halen.
        r = run(["docker", "exec", "gp-restore-app", "ls", "-t", "/var/www/html/backups"])
        sql_name = next((l.strip() for l in r.stdout.splitlines() if l.strip().endswith((".sql",".sql.gz"))), "")
        step("mysqldump-bestand bestaat", bool(sql_name), sql_name)
        sql_path = tmp / "dump.sql"
        r = run(["docker", "cp", f"gp-restore-app:/var/www/html/backups/{sql_name}", str(sql_path)])
        size = sql_path.stat().st_size if sql_path.exists() else 0
        step("mysqldump gekopieerd", r.returncode == 0 and size > 10000, f"{size} bytes")

        # ── Fase B: vernietig alles, JSON-restore op lege stack ──
        down()
        r = run(["docker", "volume", "ls", "--format", "{{.Name}}"])
        step("volumes vernietigd", PROJECT not in r.stdout)
        up()
        status, token = login("admin@garagepro.local", "demo1234")
        step("lege stack: seed-admin login", status == 200 and bool(token), f"HTTP {status}")
        api.token = token
        step("lege stack: marker-data afwezig", find_marker_customer() == [])

        tampered = json.loads(json.dumps(backup))
        tampered["tables"]["customers"][0]["name"] = "GEMANIPULEERD"
        tampered["current_password"] = "demo1234"
        status, _, payload = api.data("POST", "/restore", tampered)
        code = (payload.get("error") or {}).get("code") or payload.get("code")
        step("negatieve checksum-test geweigerd", status == 422 and code == "CHECKSUM_MISMATCH",
             f"HTTP {status} code={code}")
        step("na geweigerde restore nog steeds geen marker-data",
             find_marker_customer() == [])

        body = dict(backup)
        body["current_password"] = "demo1234"
        body["mode"] = "replace"
        status, restored, payload = api.data("POST", "/restore", body)
        step("JSON-restore (replace)", status == 200, f"HTTP {status} {json.dumps(payload)[-900:]}")
        results = (restored or {}).get("results", {})
        for table in ("customers", "vehicles", "invoices"):
            got = (results.get(table) or {}).get("rows")
            step(f"row_count {table} klopt", got == counts.get(table),
                 f"restore={got} backup={counts.get(table)}")
        found = find_marker_customer()
        step("marker-klant terug na JSON-restore", len(found) == 1,
             f"id={(found[0].get('id') if found else None)}")
        status, inv2, _ = api.data("GET", f"/invoices/{invoice_id}")
        step("marker-factuur terug na JSON-restore",
             status == 200 and marker in json.dumps(inv2),
             f"HTTP {status} nummer={(inv2 or {}).get('invoice_number') or (inv2 or {}).get('number')}")
        status, _ = login(extra_email, extra_pass)
        step("extra gebruiker NIET terug via JSON (bewust uitgesloten)",
             status != 200, f"HTTP {status}")
        status, token = login("admin@garagepro.local", "demo1234")
        step("admin terug via seed van nieuwe stack", status == 200 and bool(token),
             f"HTTP {status}")

        # ── Fase C: vernietig opnieuw, mysqldump = volledige DR ──
        down()
        up()
        import gzip
        opener = gzip.open if sql_name.endswith(".gz") else open
        with opener(sql_path, "rb") as fh:
            dump_bytes = fh.read()
        r = subprocess.run(
            ["docker", "exec", "-i", "gp-restore-db", "mariadb",
             "-uroot", f"-p{root_pass}", "garagepro"],
            input=dump_bytes, capture_output=True, cwd=ROOT)
        step("mysqldump-import in lege stack", r.returncode == 0,
             (r.stderr or b"").decode(errors="replace")[-200:] if r.returncode else f"{size} bytes")
        # App opnieuw starten zodat caches/connections vers zijn.
        run(compose + ["restart", "app"])
        for _ in range(40):
            try:
                status, _ = api.call("GET", "/health/ping", auth=False)
                if status == 200:
                    break
            except Exception:
                pass
            time.sleep(3)
        status, token = login("admin@garagepro.local", "demo1234")
        step("na mysqldump: admin-login", status == 200 and bool(token), f"HTTP {status}")
        api.token = token
        step("na mysqldump: marker-klant terug", len(find_marker_customer()) == 1)
        status, inv3, _ = api.data("GET", f"/invoices/{invoice_id}")
        step("na mysqldump: marker-factuur terug",
             status == 200 and marker in json.dumps(inv3), f"HTTP {status}")
        status, extra_token = login(extra_email, extra_pass)
        step("na mysqldump: extra gebruiker terug (volledige DR)",
             status == 200 and bool(extra_token), f"HTTP {status}")
    finally:
        down()
        for f in tmp.iterdir():
            f.unlink(missing_ok=True)
        tmp.rmdir()
        print("Opruiming: wegwerp-stack + volumes + tempbestanden verwijderd.")

    failed = [n for n, ok in RESULTS if not ok]
    print(f"\n{len(RESULTS) - len(failed)}/{len(RESULTS)} PASS, marker={marker}")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
