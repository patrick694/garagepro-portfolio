#!/usr/bin/env python3
"""GaragePro end-to-end simulatie via de echte REST API (alleen stdlib).

Doorloopt de volledige garageflow met uniek SIM-gemarkeerde testdata:
klant (zakelijk, geldig BE btw-nummer) -> voertuig -> werkorder ->
planning -> werkbrug/tijdregistratie -> werkorderlijnen (arbeid 21% +
onderdeel 6% btw) -> bestelling vanuit werkorder + ontvangst ->
afronden -> factuur vanuit werkorder -> wettelijke controle (OGM/EPC/
archief) -> Peppol validate/UBL/queue -> betaallink + publieke
betaalpagina -> betaling registreren -> kasboekcontrole (geen dubbel)
-> Car-Pass queue/status -> garageregister + lock/export -> audit-log
-> archief-export -> CODA-matchbaarheid (alleen lezen, geen import).

Elke stap print PASS/WARN/FAIL met bewijs; aan het einde volgt een
JSON-samenvatting. Exitcode 1 als een stap FAIL is.

Gebruik (geen secrets in de repo; wachtwoord via env of argument):

    GARAGEPRO_EMAIL=admin@garagepro.local GARAGEPRO_PASSWORD=... \
        python3 tools/simulate_workflow.py

Opties: --base-url, --email, --password, --keep-data, --marker,
--skip-seed-check. Zie docs/SIMULATIE.md.

Cleanup: standaard wordt SIM-data in veilige volgorde via de API
verwijderd waar dat veilig kan. Wettelijke/onwijzigbare records
(uitgegeven+betaalde factuur, vergrendeld garageregister, kasboek-
boeking, audit-sporen) en records die door guards beschermd worden
(werkorder INVOICED, klant/voertuig met relaties, geleverde
bestelling) blijven bewust staan, SIM-gemarkeerd en gerapporteerd.
Er wordt nooit rechtstreeks in de database gerommeld.
"""

from __future__ import annotations

import argparse
import datetime as dt
import hashlib
import json
import os
import re
import sys
import urllib.error
import urllib.parse
import urllib.request
from decimal import Decimal, ROUND_HALF_UP

CENT = Decimal("0.01")


def money(value) -> Decimal:
    return Decimal(str(value)).quantize(CENT, rounding=ROUND_HALF_UP)


def be_vat_number(seed: str) -> str:
    """Geldig Belgisch btw-nummer (mod97) afgeleid van de SIM-marker."""
    digits = re.sub(r"\D", "", hashlib.sha256(seed.encode()).hexdigest())
    base = "0" + (digits + "1234567")[:7]  # 8 cijfers, start met 0
    check = 97 - (int(base) % 97)
    return f"BE{base}{check:02d}"


def be_vat_valid(vat: str) -> bool:
    m = re.fullmatch(r"BE(\d{8})(\d{2})", vat.replace(" ", "").replace(".", ""))
    return bool(m) and int(m.group(2)) == 97 - (int(m.group(1)) % 97)


def ogm_valid(ref: str) -> bool:
    digits = re.sub(r"\D", "", ref or "")
    if len(digits) != 12:
        return False
    expected = int(digits[:10]) % 97 or 97
    return expected == int(digits[10:])


class Api:
    def __init__(self, base_url: str):
        self.base = base_url.rstrip("/")
        self.token = None

    def call(self, method, path, body=None, auth=True):
        url = self.base + path
        data = json.dumps(body).encode() if body is not None else None
        headers = {"Content-Type": "application/json", "Accept": "application/json"}
        if auth and self.token:
            headers["Authorization"] = "Bearer " + self.token
        req = urllib.request.Request(url, data=data, headers=headers, method=method)
        try:
            with urllib.request.urlopen(req, timeout=30) as resp:
                raw = resp.read().decode("utf-8", "replace")
                return resp.status, self._parse(raw), raw
        except urllib.error.HTTPError as e:
            raw = e.read().decode("utf-8", "replace")
            return e.code, self._parse(raw), raw
        except urllib.error.URLError as e:
            return 0, {"error": {"message": str(e)}}, str(e)

    @staticmethod
    def _parse(raw):
        try:
            return json.loads(raw)
        except (ValueError, TypeError):
            return {}

    def data(self, method, path, body=None, auth=True):
        status, payload, raw = self.call(method, path, body, auth=auth)
        return status, (payload.get("data") if isinstance(payload, dict) else None), payload, raw


def items_of(data):
    if isinstance(data, list):
        return data
    if isinstance(data, dict):
        for key in ("items", "data", "invoices"):
            if isinstance(data.get(key), list):
                return data[key]
    return []


def total_of(data, items):
    if isinstance(data, dict):
        if isinstance(data.get("total"), (int, float)):
            return int(data["total"])
        pag = data.get("pagination")
        if isinstance(pag, dict) and isinstance(pag.get("total"), (int, float)):
            return int(pag["total"])
    return len(items)


class Sim:
    def __init__(self, api: Api, marker: str):
        self.api = api
        self.marker = marker
        self.steps = []
        self.ids = {}
        self.amounts = {}
        self.cleanup = []
        self.findings = []

    def step(self, name, ok, detail="", warn=False):
        status = "PASS" if ok else ("WARN" if warn else "FAIL")
        self.steps.append({"step": name, "status": status, "detail": detail})
        print(f"[{status}] {name}" + (f" — {detail}" if detail else ""), flush=True)
        return ok

    def require(self, name, condition, detail=""):
        if not self.step(name, bool(condition), detail):
            raise RuntimeError(f"Stap gefaald: {name} ({detail})")

    # -- helpers ---------------------------------------------------------
    def list_all(self, path):
        status, data, _, _ = self.api.data("GET", f"{path}?per_page=100")
        items = items_of(data)
        return status, items, total_of(data, items)

    def snapshot(self):
        snap = {}
        for name, path in (("customers", "/customers"), ("vehicles", "/vehicles"),
                           ("workorders", "/workorders"), ("invoices", "/invoices")):
            status, items, total = self.list_all(path)
            snap[name] = {"total": total, "ids": sorted(int(i["id"]) for i in items if i.get("id") is not None)}
        return snap


def main() -> int:
    ap = argparse.ArgumentParser(description="GaragePro end-to-end simulatie via de API")
    ap.add_argument("--base-url", default=os.environ.get("GARAGEPRO_BASE_URL", "http://127.0.0.1:8099/api/v1"))
    ap.add_argument("--email", default=os.environ.get("GARAGEPRO_EMAIL", ""))
    ap.add_argument("--password", default=os.environ.get("GARAGEPRO_PASSWORD", ""))
    ap.add_argument("--keep-data", action="store_true", help="SIM-data niet opruimen")
    ap.add_argument("--marker", default="", help="vaste SIM-marker (standaard: uniek per run)")
    ap.add_argument("--skip-seed-check", action="store_true", help="seed-baselinecontrole overslaan")
    args = ap.parse_args()

    if not args.email or not args.password:
        print("FOUT: geef --email/--password of GARAGEPRO_EMAIL/GARAGEPRO_PASSWORD op "
              "(nooit secrets in de repo).", file=sys.stderr)
        return 2

    marker = args.marker or "SIM-" + dt.datetime.now().strftime("%Y%m%d%H%M%S")
    api = Api(args.base_url)
    sim = Sim(api, marker)
    today = dt.date.today()
    suffix = hashlib.sha256(marker.encode()).hexdigest()
    vat = be_vat_number(marker)
    plate = f"1-SIM-{int(suffix[:4], 16) % 1000:03d}"
    # Geldig ISO 3779-VIN (EU-stijl, geen I/O/Q): WVWZZZ1KZ + 8 cijfers.
    vin = ("WVWZZZ1KZ" + re.sub(r"\D", "", suffix) + "0" * 8)[:17]
    print(f"=== GaragePro simulatie {marker} tegen {args.base_url} ===")

    baseline = {}
    try:
        # 1. Login + baseline -------------------------------------------
        status, data, payload, _ = api.data("POST", "/auth/login",
                                            {"email": args.email, "password": args.password}, auth=False)
        sim.require("login", status == 200 and data and data.get("token"),
                    f"HTTP {status}")
        api.token = data["token"]

        baseline = sim.snapshot()
        sim.step("baseline snapshot", True,
                 ", ".join(f"{k}={v['total']}" for k, v in baseline.items()))

        # 2. Klant (zakelijk, geldig BE btw) -----------------------------
        sim.require("btw-nummer mod97 zelfcontrole", be_vat_valid(vat), vat)
        status, data, payload, _ = api.data("POST", "/customers", {
            "type": "zakelijk",
            "name": f"{marker} Testbedrijf BV",
            "company_name": f"{marker} Testbedrijf BV",
            "email": f"{marker.lower()}@example.be",
            "phone": "+32 470 00 00 00",
            "address": "Simulatiestraat 1",
            "city": "Gent",
            "postal_code": "9000",
            "country": "België",
            "vat_number": vat,
            "notes": f"{marker} end-to-end simulatie",
            "gdpr_consent": 1,
        })
        customer_id = int((data or {}).get("id") or 0)
        sim.require("klant aanmaken", status in (200, 201) and customer_id > 0,
                    f"HTTP {status} id={customer_id} btw={vat}")
        sim.ids["customer_id"] = customer_id

        # 3. Voertuig -----------------------------------------------------
        mileage = 120000 + int(suffix[4:8], 16) % 50000
        status, data, payload, _ = api.data("POST", "/vehicles", {
            "customer_id": customer_id,
            "license_plate": plate,
            "vin": vin,
            "make": "Simulatie",
            "model": marker,
            "year": 2021,
            "fuel_type": "diesel",
            "mileage": mileage,
            "color": "Grijs",
            "notes": f"{marker} simulatievoertuig",
        })
        vehicle_id = int((data or {}).get("id") or 0)
        sim.require("voertuig aanmaken", status in (200, 201) and vehicle_id > 0,
                    f"HTTP {status} id={vehicle_id} plaat={plate} VIN={vin} km={mileage}")
        sim.ids["vehicle_id"] = vehicle_id
        sim.ids["vin"] = vin
        sim.step("voertuig VIN genormaliseerd + controlecijferveld",
                 (data or {}).get("vin") == vin
                 and "vin_check_digit_valid" in (data or {})
                 and "vin_warning" in (data or {}),
                 f"vin={(data or {}).get('vin')} "
                 f"check_digit={(data or {}).get('vin_check_digit_valid')}")

        # Ongeldig VIN (I erin) en duplicaat onder actief voertuig.
        status, data, payload, _ = api.data("POST", "/vehicles", {
            "customer_id": customer_id, "license_plate": plate + "X",
            "vin": "WVWZZZ1KIAW000101", "make": "Simulatie", "model": marker,
        })
        sim.step("ongeldig VIN geweigerd (422)", status == 422, f"HTTP {status}")
        status, data, payload, _ = api.data("POST", "/vehicles", {
            "customer_id": customer_id, "license_plate": plate + "Y",
            "vin": vin.lower(), "make": "Simulatie", "model": marker,
        })
        sim.step("duplicaat VIN actief voertuig geweigerd (409)",
                 status == 409, f"HTTP {status}")

        # Globaal zoeken + voertuigen zoeken op VIN-deelstring.
        status, data, payload, _ = api.data(
            "GET", "/search?query=" + urllib.parse.quote(vin[9:]))
        found_vehicles = ((data or {}).get("results") or {}).get("vehicles") or []
        sim.step("globaal zoeken op VIN-deelstring",
                 status == 200 and any(int(v.get("id") or 0) == vehicle_id
                                        for v in found_vehicles),
                 f"HTTP {status} voertuigen={len(found_vehicles)}")

        # Aankoopregistratie (vloot) vereist VIN; met VIN lukt het.
        status, data, payload, _ = api.data("POST", "/fleet", {
            "make": "Simulatie", "model": marker, "license_plate": plate + "F",
            "purchase_price": 10000,
        })
        sim.step("aankoop zonder VIN geweigerd (422)", status == 422, f"HTTP {status}")
        fleet_vin = ("WF0XXXTTGX" + re.sub(r"\D", "", suffix) + "0" * 7)[:17]
        status, data, payload, _ = api.data("POST", "/fleet", {
            "make": "Simulatie", "model": marker, "license_plate": plate + "F",
            "purchase_price": 10000, "vin": fleet_vin,
        })
        fleet_id = int((data or {}).get("id") or 0)
        sim.step("aankoop met VIN aangemaakt",
                 status in (200, 201) and fleet_id > 0
                 and (data or {}).get("vin") == fleet_vin,
                 f"HTTP {status} id={fleet_id} vin={fleet_vin}")
        if fleet_id:
            api.data("DELETE", f"/fleet/{fleet_id}")

        # 4. Leverancier + stockitem --------------------------------------
        status, data, payload, _ = api.data("POST", "/suppliers", {
            "name": f"{marker} Onderdelen BV",
            "email": f"{marker.lower()}-leverancier@example.be",
            "category": "onderdelen",
            "status": "actief",
            "type": "leverancier",
            "city": "Gent",
            "postal_code": "9000",
            "country": "België",
            "vat_percentage": 21,
        })
        supplier_id = int((data or {}).get("id") or 0)
        sim.require("leverancier aanmaken", status in (200, 201) and supplier_id > 0,
                    f"HTTP {status} id={supplier_id}")
        sim.ids["supplier_id"] = supplier_id

        part_code = f"{marker}-REMSET"
        status, data, payload, _ = api.data("POST", "/stock", {
            "part_code": part_code,
            "part_name": f"{marker} Remset",
            "category": "onderdelen",
            "supplier_id": supplier_id,
            "purchase_price": 30.00,
            "unit_cost": 30.00,
            "sell_price": 50.00,
            "vat_percentage": 6,
            "quantity": 0,
            "quantity_in_stock": 0,
            "minimum_quantity": 0,
            "minimum_stock": 0,
        })
        stock_id = int((data or {}).get("id") or 0)
        sim.require("stockitem aanmaken", status in (200, 201) and stock_id > 0,
                    f"HTTP {status} id={stock_id} code={part_code}")
        sim.ids["stock_item_id"] = stock_id

        # Medewerker kiezen (monteur indien aanwezig) ----------------------
        status, employees, _ = sim.list_all("/employees")
        active = [e for e in employees if str(e.get("is_active", 1)) in ("1", "True", "true")]
        employee = next((e for e in active if e.get("role") == "monteur"), active[0] if active else None)
        sim.require("medewerker beschikbaar", employee is not None,
                    f"id={employee.get('id') if employee else '-'}")
        employee_id = int(employee["id"])
        hourly_rate = money(employee.get("hourly_rate") or 0)
        sim.ids["employee_id"] = employee_id

        # 5. Werkorder ------------------------------------------------------
        planned = today + dt.timedelta(days=7)
        status, data, payload, _ = api.data("POST", "/workorders", {
            "customer_id": customer_id,
            "vehicle_id": vehicle_id,
            "description": f"{marker} Periodiek onderhoud en remmen vervangen",
            "priority": "MEDIUM",
            "assigned_to": employee_id,
            "planned_date": planned.isoformat(),
            "estimated_hours": 1.5,
            "km_in": mileage,
            "km_out": mileage + 5,
            "notes": f"{marker} simulatie werkorder",
        })
        wo_id = int((data or {}).get("id") or 0)
        sim.require("werkorder aanmaken", status in (200, 201) and wo_id > 0,
                    f"HTTP {status} id={wo_id} nummer={(data or {}).get('workorder_number')} "
                    f"status={(data or {}).get('status')}")
        sim.ids["workorder_id"] = wo_id
        sim.ids["workorder_number"] = (data or {}).get("workorder_number")

        # 6. Planning (toekomst, zonder overlap) ----------------------------
        planning_id = 0
        planning_detail = ""
        for day_offset in range(7, 67):
            day = today + dt.timedelta(days=day_offset)
            if day.weekday() == 6:  # zondag overslaan
                continue
            for start, end in (("08:00", "09:30"), ("10:00", "11:30"),
                               ("13:00", "14:30"), ("15:00", "16:30")):
                status, data, payload, _ = api.data("POST", "/planning", {
                    "employee_id": employee_id,
                    "workorder_id": wo_id,
                    "title": f"{marker} Werkbrug onderhoud",
                    "description": f"{marker} planning simulatie",
                    "date": day.isoformat(),
                    "start_time": start,
                    "end_time": end,
                    "status": "gepland",
                })
                if status in (200, 201) and (data or {}).get("id"):
                    planning_id = int(data["id"])
                    planning_detail = f"id={planning_id} {day} {start}-{end}"
                    break
                planning_detail = f"laatste poging HTTP {status}"
            if planning_id:
                break
        sim.require("planning zonder overlap", planning_id > 0, planning_detail)
        sim.ids["planning_id"] = planning_id

        # 7. Werkbrug: status + tijdregistratie -----------------------------
        def change_status(new_status):
            s, d, p, _ = api.data("POST", f"/workorders/{wo_id}/change-status",
                                  {"status": new_status, "reason": f"{marker} simulatie"})
            return s, d

        status, data = change_status("IN_PROGRESS")
        sim.require("werkorder IN_PROGRESS", status == 200 and (data or {}).get("new_status") == "IN_PROGRESS",
                    f"HTTP {status}")

        status, data, payload, _ = api.data("POST", "/time-entries", {
            "employee_id": employee_id,
            "workorder_id": wo_id,
            "date": today.isoformat(),
            "start_time": "09:00",
            "end_time": "10:30",
            "break_minutes": 0,
            "description": f"{marker} arbeid werkbrug",
            "status": "afgerond",
        })
        time_id = int((data or {}).get("id") or 0)
        sim.require("tijdregistratie 1,5u", status in (200, 201) and time_id > 0,
                    f"HTTP {status} id={time_id}")
        sim.ids["time_entry_id"] = time_id

        status, data, payload, _ = api.data("POST", f"/workorder-costs/{wo_id}/sync-time", {})
        sync = (data or {}).get("data") or data or {}
        sim.require("tijdsync arbeid",
                    status == 200 and money(sync.get("actual_hours") or 0) == Decimal("1.50"),
                    f"HTTP {status} actual_hours={sync.get('actual_hours')} "
                    f"actual_cost={sync.get('actual_cost')} (tarief {hourly_rate})")

        # 8. Werkorderlijnen: arbeid 21% + onderdeel 6% ----------------------
        # arbeid 1,5 x 60 @21% = 90,00 + 18,90 ; onderdeel 2 x 50 @6% = 100,00 + 6,00
        expected = {"subtotal": Decimal("190.00"), "vat": Decimal("24.90"), "total": Decimal("214.90")}
        status, data, payload, _ = api.data("POST", "/workorder-lines", {
            "workorder_id": wo_id, "type": "arbeid",
            "description": f"{marker} Arbeid onderhoud",
            "quantity": 1.5, "unit_price": 60.00, "vat_percentage": 21,
        })
        labor_line = int((data or {}).get("id") or 0)
        sim.require("werkorderlijn arbeid 21%", status in (200, 201) and labor_line > 0,
                    f"HTTP {status} id={labor_line}")
        status, data, payload, _ = api.data("POST", "/workorder-lines", {
            "workorder_id": wo_id, "type": "onderdeel",
            "description": f"{marker} Remset",
            "quantity": 2, "unit_price": 50.00, "vat_percentage": 6,
            "stock_item_id": stock_id,
        })
        part_line = int((data or {}).get("id") or 0)
        sim.require("werkorderlijn onderdeel 6%", status in (200, 201) and part_line > 0,
                    f"HTTP {status} id={part_line}")
        sim.ids["workorder_line_ids"] = [labor_line, part_line]

        status, data, payload, _ = api.data("GET", f"/workorder-costs/{wo_id}")
        cost_blob = json.dumps(data or {})
        sim.step("kostprijs arbeid+materiaal zichtbaar",
                 status == 200 and "90" in cost_blob and "100" in cost_blob,
                 f"HTTP {status}")

        # 9. Wachten op onderdelen -> bestelling -> ontvangst ----------------
        status, data = change_status("WAITING_PARTS")
        sim.require("werkorder WAITING_PARTS", status == 200, f"HTTP {status}")

        status, data, payload, _ = api.data("POST", f"/orders/from-workorder/{wo_id}", {})
        orders = (data or {}).get("orders") or []
        order_id = int(orders[0].get("order_id") or 0) if orders else 0
        sim.require("bestelling from-workorder", status in (200, 201) and order_id > 0,
                    f"HTTP {status} orders_created={(data or {}).get('orders_created')} id={order_id}")
        sim.ids["order_id"] = order_id

        # SIM-markeer de bestelling als de API dat toelaat (notes).
        api.data("PUT", f"/orders/{order_id}", {"notes": f"{marker} simulatie bestelling"})

        status, data, payload, _ = api.data("PATCH", f"/orders/{order_id}/status",
                                            {"status": "ORDERED", "notes": f"{marker} besteld"})
        sim.require("bestelling ORDERED", status == 200, f"HTTP {status}")

        status, data, payload, _ = api.data("GET", f"/orders/{order_id}/items")
        order_items = items_of(data)
        sim.require("bestelitems aanwezig", status == 200 and len(order_items) >= 1,
                    f"HTTP {status} items={len(order_items)}")
        receive = [{"item_id": int(i["id"]), "received_quantity": int(i.get("quantity") or 1)}
                   for i in order_items]
        status, data, payload, _ = api.data("POST", f"/orders/{order_id}/receive", {"items": receive})
        sim.require("bestelling ontvangen", status == 200, f"HTTP {status} {data}")

        status, data, payload, _ = api.data("GET", f"/orders/{order_id}")
        order_status = (data or {}).get("status") or ((data or {}).get("order") or {}).get("status")
        sim.step("bestellingstatus na ontvangst", order_status in ("DELIVERED", "PARTIALLY_DELIVERED"),
                 f"status={order_status}")

        status, data, payload, _ = api.data("GET", f"/stock/{stock_id}")
        stock_qty = (data or {}).get("quantity_in_stock", (data or {}).get("quantity"))
        sim.step("voorraad opgeboekt na ontvangst (exact 2, geen dubbeltelling)",
                 stock_qty is not None and int(stock_qty) == 2
                 and int((data or {}).get("quantity") or -1) == 2,
                 f"quantity={(data or {}).get('quantity')} quantity_in_stock={stock_qty}")

        # 10. Afronden ---------------------------------------------------------
        status, data = change_status("IN_PROGRESS")
        sim.require("werkorder terug IN_PROGRESS", status == 200, f"HTTP {status}")
        status, data = change_status("COMPLETED")
        sim.require("werkorder COMPLETED", status == 200 and (data or {}).get("new_status") == "COMPLETED",
                    f"HTTP {status}")

        # 11. Factuur from-workorder -------------------------------------------
        status, data, payload, _ = api.data("POST", f"/invoices/from-workorder/{wo_id}", {})
        invoice = (data or {}).get("invoice") or data or {}
        invoice_lines = (data or {}).get("lines") or []
        invoice_id = int(invoice.get("id") or 0)
        sim.require("factuur from-workorder", status in (200, 201) and invoice_id > 0,
                    f"HTTP {status} id={invoice_id} nummer={invoice.get('invoice_number')} "
                    f"status={invoice.get('payment_status')}")
        sim.ids["invoice_id"] = invoice_id
        sim.ids["invoice_number"] = invoice.get("invoice_number")
        # GP-006: concept heeft nog geen definitief nummer/OGM.
        sim.require("concept zonder definitief nummer (GP-006)",
                    str(invoice.get("invoice_number") or "").startswith("CONCEPT-")
                    and not invoice.get("structured_reference"),
                    f"nummer={invoice.get('invoice_number')} "
                    f"ogm={invoice.get('structured_reference')}")

        # SIM-markeer via notes zolang het een concept is. De
        # klantreferentie is verplicht voor Peppol (GP-066/R003);
        # zonder referentie faalt peppol validate terecht.
        api.data("PUT", f"/invoices/{invoice_id}",
                 {"notes": f"{marker} simulatie factuur",
                  "buyer_reference": f"SIM-{marker}"})

        status, data, payload, _ = api.data("GET", f"/invoices/{invoice_id}")
        inv = data or {}
        if not invoice_lines:
            invoice_lines = inv.get("lines") or []
        subtotal, vat_amount, total = (money(inv.get("subtotal") or 0),
                                       money(inv.get("vat_amount") or 0),
                                       money(inv.get("total") or 0))
        sim.amounts = {"subtotal_excl_vat": str(subtotal), "vat_amount": str(vat_amount),
                       "total_incl_vat": str(total)}
        sim.require("factuurlijnen + totalen",
                    len(invoice_lines) == 2 and subtotal == expected["subtotal"]
                    and vat_amount == expected["vat"] and total == expected["total"],
                    f"lijnen={len(invoice_lines)} subtotaal={subtotal} btw={vat_amount} totaal={total} "
                    f"(verwacht {expected['subtotal']}/{expected['vat']}/{expected['total']})")

        status, data, payload, _ = api.data("GET", f"/workorders/{wo_id}")
        sim.step("werkorder INVOICED na facturatie", (data or {}).get("status") == "INVOICED",
                 f"status={(data or {}).get('status')}")

        # 12. Factuur uitgeven + wettelijke controle -----------------------------
        status, data, payload, _ = api.data("PUT", f"/invoices/{invoice_id}",
                                            {"payment_status": "open"})
        sim.require("factuur uitgeven (open)", status == 200, f"HTTP {status}")

        status, legal, payload, _ = api.data("GET", f"/invoices/{invoice_id}/legal")
        legal = legal or {}
        ogm = legal.get("structured_reference") or ""
        # GP-006: pas bij uitgifte ontstaat het definitieve nummer;
        # UBL/kasboek hieronder moeten dat nummer gebruiken.
        sim.ids["invoice_number"] = legal.get("invoice_number")
        sim.require("definitief nummer bij uitgifte (GP-006)",
                    bool(sim.ids["invoice_number"])
                    and not str(sim.ids["invoice_number"]).startswith("CONCEPT-"),
                    f"nummer={sim.ids['invoice_number']}")
        breakdown = {money(b.get("rate") or 0): b for b in legal.get("tax_breakdown") or []}
        vat21 = breakdown.get(Decimal("21.00"), {})
        vat6 = breakdown.get(Decimal("6.00"), {})
        archive = legal.get("archive") or {}
        issue_date = legal.get("issue_date") or today.isoformat()
        retain_expected = (dt.date.fromisoformat(issue_date).replace(
            year=dt.date.fromisoformat(issue_date).year + 10)).isoformat()
        sim.require("legal: btw per tarief",
                    status == 200
                    and money(vat21.get("taxable") or 0) == Decimal("90.00")
                    and money(vat21.get("vat") or 0) == Decimal("18.90")
                    and money(vat6.get("taxable") or 0) == Decimal("100.00")
                    and money(vat6.get("vat") or 0) == Decimal("6.00"),
                    f"21%: {vat21.get('taxable')}/{vat21.get('vat')} 6%: {vat6.get('taxable')}/{vat6.get('vat')}")
        sim.require("legal: OGM mod97", ogm_valid(ogm), ogm)
        legal_vehicle = legal.get("vehicle") or {}
        sim.step("legal: chassisnummer vermeld",
                 legal.get("vin") == vin and legal_vehicle.get("vin") == vin
                 and legal_vehicle.get("license_plate") == plate,
                 f"vin={legal.get('vin')} plaat={legal_vehicle.get('license_plate')}")
        sim.ids["structured_reference"] = ogm
        epc = legal.get("epc_payload") or ""
        if epc:
            sim.step("legal: EPC payload",
                     f"EUR{total:.2f}" in epc and re.sub(r"\D", "", ogm) in epc,
                     "bedrag + OGM-cijfers aanwezig")
        else:
            sim.step("legal: EPC payload", False,
                     f"geen payload; epc_errors={legal.get('epc_errors')}", warn=True)
            sim.findings.append(f"EPC payload ontbreekt: {legal.get('epc_errors')}")
        sim.step("legal: vermeldingen + archief",
                 isinstance(legal.get("legal_mentions"), list)
                 and archive.get("retain_until") == retain_expected
                 and bool(archive.get("archive_hash")) and bool(archive.get("issued_at")),
                 f"mentions={legal.get('legal_mentions')} retain_until={archive.get('retain_until')} "
                 f"hash={'ja' if archive.get('archive_hash') else 'nee'}")

        # 13. Peppol validate + UBL + queue/status --------------------------------
        status, data, payload, _ = api.data("POST", f"/peppol/validate/{invoice_id}", {})
        sim.require("peppol validate", status == 200 and (data or {}).get("valid") is True,
                    f"HTTP {status} valid={(data or {}).get('valid')} errors={(data or {}).get('errors')}")

        status, data, payload, raw = api.data("GET", f"/peppol/ubl/{invoice_id}?format=xml")
        ubl = raw or ""
        sim.require("peppol UBL download",
                    status == 200 and "<Invoice" in ubl
                    and str(sim.ids["invoice_number"]) in ubl
                    and vat in ubl.replace(" ", "")
                    and f"{total:.2f}" in ubl
                    and f"Chassisnummer (VIN): {vin}" in ubl
                    and "<cbc:BuyerReference>" in ubl,
                    f"HTTP {status} bytes={len(ubl)} vin_note={'Chassisnummer' in ubl}")

        status, data, payload, _ = api.data("POST", f"/peppol/queue/{invoice_id}", {})
        if status in (200, 201, 202):
            sim.step("peppol queue", True, f"HTTP {status} status={(data or {}).get('status')} "
                                           f"job={(data or {}).get('job_id')}")
            sim.ids["peppol_queue"] = (data or {}).get("status")
        else:
            err = ((payload or {}).get("error") or {}).get("message", "")
            sim.step("peppol queue", False, f"HTTP {status} eerlijk geweigerd: {err}", warn=True)
            sim.findings.append(f"Peppol queue geweigerd (HTTP {status}): {err}")
            sim.ids["peppol_queue"] = f"geweigerd HTTP {status}"

        status, data, payload, _ = api.data("GET", f"/peppol/status/{invoice_id}")
        peppol_status = (data or {}).get("status")
        sim.step("peppol status", status == 200 and peppol_status in
                 ("queued", "sent", "delivered", "failed", None),
                 f"HTTP {status} status={peppol_status} error={(data or {}).get('error')}")
        sim.ids["peppol_status"] = peppol_status

        # 14. Betaallink + publieke betaalpagina -----------------------------------
        status, data, payload, _ = api.data("POST", f"/invoices/{invoice_id}/payment-link", {})
        token = (data or {}).get("token") or ""
        sim.require("betaallink aanmaken", status in (200, 201) and len(token) >= 32,
                    f"HTTP {status} url=/betaal/<token verborgen>")
        status, pub, payload, raw_pub = api.data("GET", f"/public/payment/{token}", auth=False)
        pub = pub or {}
        pii_leak = any(s in raw_pub for s in (marker, vat, f"{marker.lower()}@example.be"))
        sim.require("publieke betaalpagina (bedrag/OGM, geen PII)",
                    status == 200 and money(pub.get("amount_due") or 0) == total
                    and pub.get("structured_communication") == ogm and not pii_leak,
                    f"HTTP {status} amount_due={pub.get('amount_due')} "
                    f"ogm_match={pub.get('structured_communication') == ogm} pii_leak={pii_leak}")

        # 15. Betaling registreren + kasboek (geen dubbel) --------------------------
        status, data, payload, _ = api.data("PUT", f"/invoices/{invoice_id}", {
            "payment_status": "betaald", "payment_type": "overschrijving",
        })
        sim.require("betaling registreren (betaald/overschrijving)", status == 200, f"HTTP {status}")

        def cashbook_entries():
            s, d, _, _ = api.data(
                "GET", "/cashbook?per_page=100&category=factuur_betaling&search="
                + urllib.parse.quote(str(sim.ids["invoice_number"])))
            return [e for e in items_of(d)
                    if str(e.get("reference")) == str(sim.ids["invoice_number"])
                    and e.get("category") == "factuur_betaling"]

        entries = cashbook_entries()
        sim.require("kasboekboeking exact restbedrag",
                    len(entries) == 1 and money(entries[0].get("amount") or 0) == total,
                    f"boekingen={len(entries)} bedrag={entries[0].get('amount') if entries else '-'} "
                    f"verwacht={total} id={entries[0].get('id') if entries else '-'}")
        if entries:
            sim.ids["cashbook_entry_id"] = int(entries[0]["id"])

        # Herhaling mag geen tweede boeking maken.
        status, data, payload, _ = api.data("PUT", f"/invoices/{invoice_id}",
                                            {"payment_status": "betaald"})
        entries_after = cashbook_entries()
        sim.step("geen dubbele kasboekboeking bij herhaling",
                 len(entries_after) == 1,
                 f"herhaal-PUT HTTP {status}, boekingen={len(entries_after)}")

        status, data, payload, _ = api.data("GET", f"/invoices/{invoice_id}")
        sim.step("factuurstatus betaald", (data or {}).get("payment_status") == "betaald",
                 f"status={(data or {}).get('payment_status')} payment_type={(data or {}).get('payment_type')}")

        # Verkoop onder margeregeling zonder VIN wordt geweigerd.
        status, data, payload, _ = api.data("POST", "/invoices", {
            "customer_id": customer_id, "vat_regime": "margeregeling",
            "subtotal": 100, "vat_amount": 0,
        })
        sim.step("margeregeling-verkoop zonder VIN geweigerd (422)",
                 status == 422, f"HTTP {status}")

        # Onderdelen zoeken in VIN-context: remset is op dit voertuig
        # gebruikt en moet bovenaan staan met used_for_vin.
        status, data, payload, _ = api.data(
            "GET", "/stock?vin=" + urllib.parse.quote(vin)
            + "&search=" + urllib.parse.quote(marker))
        vin_context = (data or {}).get("vin_context") or {}
        stock_items = items_of(data)
        sim.step("onderdelen zoeken op VIN (context + eerder gebruikt)",
                 status == 200 and vin_context.get("found") is True
                 and (vin_context.get("vehicle") or {}).get("vin") == vin
                 and any(int(i.get("id") or 0) == stock_id
                         and i.get("used_for_vin") in (True, 1)
                         for i in stock_items),
                 f"HTTP {status} source={vin_context.get('compatibility_source')} "
                 f"items={len(stock_items)}")

        # 16. Car-Pass queue/status (mock/eerlijk) ----------------------------------
        status, data, payload, _ = api.data("GET", "/carpass/standard-terms")
        sim.step("carpass standard-terms", status == 200 and bool((data or {}).get("activities")),
                 f"HTTP {status} activities={len((data or {}).get('activities') or [])}")
        status, data, payload, _ = api.data("POST", f"/carpass/queue/{wo_id}", {
            "mileage": mileage + 5,
            "work_description": f"{marker} Periodiek onderhoud uitgevoerd",
        })
        if status in (200, 201, 202):
            sim.step("carpass queue (VIN primair)",
                     (data or {}).get("vin") == vin
                     and (data or {}).get("identification") == "vin",
                     f"HTTP {status} status={(data or {}).get('status')} "
                     f"vin={(data or {}).get('vin')} "
                     f"identification={(data or {}).get('identification')}")
            sim.ids["carpass_queue"] = (data or {}).get("status")
            carpass_observation_id = (data or {}).get("observation_id")
            # GP-069: dubbele queue geeft dezelfde observatie terug.
            status, data, payload, _ = api.data("POST", f"/carpass/queue/{wo_id}", {
                "mileage": mileage + 999,
                "work_description": f"{marker} dubbele queue mag niets wijzigen",
            })
            sim.step("carpass dubbele queue idempotent",
                     status in (200, 201, 202)
                     and (data or {}).get("duplicate") is True
                     and (data or {}).get("observation_id") == carpass_observation_id,
                     f"HTTP {status} duplicate={(data or {}).get('duplicate')} "
                     f"observation_id={(data or {}).get('observation_id')}")
            # GP-069: ongeldige body wordt geweigerd (422).
            status, data, payload, _ = api.data("POST", f"/carpass/queue/{wo_id}", {
                "mileage": -5,
            })
            sim.step("carpass ongeldige km geweigerd (422)", status == 422,
                     f"HTTP {status}")
            # GP-068: alleen in mock-modus direct versturen; de flow
            # stuurt dan observatie + werkbeschrijving en controleert
            # de status. Nooit een echte Car-Pass-call vanuit de sim.
            status, settings, payload, _ = api.data("GET", "/carpass/settings")
            if status == 200 and (settings or {}).get("mock_mode"):
                status, data, payload, _ = api.data(
                    "POST", f"/carpass/submit/{wo_id}", {})
                sim.step("carpass submit + werkbeschrijving + status (mock)",
                         status == 200
                         and (data or {}).get("description_sent") is True
                         and (data or {}).get("status") == "processed",
                         f"HTTP {status} status={(data or {}).get('status')} "
                         f"description_sent={(data or {}).get('description_sent')}")
                status, data, payload, _ = api.data(
                    "POST", f"/carpass/submit/{wo_id}", {})
                sim.step("carpass dubbele submit idempotent",
                         status == 200 and (data or {}).get("duplicate") is True,
                         f"HTTP {status} duplicate={(data or {}).get('duplicate')}")
                status, data, payload, _ = api.data(
                    "POST", f"/carpass/retry/{wo_id}", {})
                sim.step("carpass retry na verwerkt idempotent",
                         status in (200, 201, 202)
                         and (data or {}).get("duplicate") is True,
                         f"HTTP {status} duplicate={(data or {}).get('duplicate')}")
            else:
                sim.step("carpass submit overgeslagen (geen mock-modus)",
                         True, f"settings HTTP {status}", warn=True)
        else:
            err = ((payload or {}).get("error") or {}).get("message", "")
            sim.step("carpass queue", False,
                     f"HTTP {status} eerlijk geweigerd (geen nep-succes): {err}", warn=True)
            sim.findings.append(f"Car-Pass queue geweigerd (HTTP {status}): {err}")
            sim.ids["carpass_queue"] = f"geweigerd HTTP {status}"
        status, data, payload, _ = api.data("GET", f"/carpass/workorder-status/{wo_id}")
        sim.step("carpass workorder-status", status == 200
                 and bool((data or {}).get("status_label")),
                 f"HTTP {status} status={(data or {}).get('status')} "
                 f"label={(data or {}).get('status_label')} "
                 f"description_sent={((data or {}).get('observation') or {}).get('description_sent')}")
        sim.ids["carpass_status"] = (data or {}).get("status")

        # 17. Garageregister: genummerd + lock + export -------------------------------
        status, data, payload, _ = api.data("POST", "/garage-register", {
            "date_in": today.isoformat(), "license_plate": plate, "code": 1,
            "description": f"{marker} zonder chassisnummer",
        })
        sim.step("register zonder chassisnummer geweigerd (422)",
                 status == 422, f"HTTP {status}")
        status, data, payload, _ = api.data("POST", "/garage-register", {
            "date_in": today.isoformat(),
            "date_out": today.isoformat(),
            "license_plate": plate,
            "chassis_number": vin,
            "vat_number_contractor": vat,
            "code": 1,
            "invoice_number": str(sim.ids["invoice_number"]),
            "description": f"{marker} simulatie garageregister",
        })
        register_id = int((data or {}).get("id") or 0)
        sequence = (data or {}).get("sequence_number")
        sim.require("garageregister entry genummerd",
                    status in (200, 201) and register_id > 0 and int(sequence or 0) > 0,
                    f"HTTP {status} id={register_id} sequence={sequence}")
        sim.ids["garage_register_id"] = register_id
        sim.ids["garage_register_sequence"] = sequence

        status, data, payload, _ = api.data("PATCH", f"/garage-register/{register_id}/lock", {})
        sim.require("garageregister lock", status == 200, f"HTTP {status}")
        status, data, payload, _ = api.data("PUT", f"/garage-register/{register_id}",
                                            {"description": f"{marker} wijziging na lock"})
        sim.step("garageregister locked = onwijzigbaar", status in (403, 422),
                 f"PUT na lock HTTP {status}")

        status, data, payload, _ = api.data("GET", "/garage-register/export?format=json")
        reg_items = items_of(data)
        numbering = (data or {}).get("numbering") or {}
        sim.step("garageregister export bevat entry + vin",
                 status == 200 and any(
                     int(i.get("id") or 0) == register_id
                     and i.get("vin") == vin
                     and i.get("chassis_number") == vin
                     for i in reg_items),
                 f"HTTP {status} total={(data or {}).get('total')} numbering={numbering}")

        # 18. Audit-log ----------------------------------------------------------------
        status, data, payload, _ = api.data("GET", "/audit-log?limit=100")
        audit_items = items_of(data)
        has_register = any(i.get("source") == "garage_register"
                           and int(i.get("entity_id") or 0) == register_id for i in audit_items)
        has_peppol = any(i.get("source") == "peppol"
                         and int(i.get("entity_id") or 0) == invoice_id for i in audit_items)
        sim.step("audit-log bevat registeracties", status == 200 and has_register,
                 f"HTTP {status} items={len(audit_items)} register={has_register} peppol={has_peppol}")
        if not has_peppol:
            sim.findings.append("Audit-log: geen peppol-entry voor deze factuur "
                                "(queue mogelijk geweigerd of nog niet gelogd)")

        # 19. Archief-export --------------------------------------------------------------
        year = dt.date.fromisoformat(issue_date).year
        status, data, payload, _ = api.data("GET", f"/invoices/archive-export?year={year}&format=json")
        arch_items = items_of(data)
        sim.require("archive-export bevat factuur",
                    status == 200 and any(int(i.get("id") or 0) == invoice_id for i in arch_items),
                    f"HTTP {status} jaar={year} count={(data or {}).get('count')}")

        # 20. CODA: alleen matchbaarheid/bereikbaarheid (geen nep-import) ------------------
        s1, coda_settings, _, _ = api.data("GET", "/coda/settings")
        s2, coda_stats, _, _ = api.data("GET", "/coda/stats")
        s3, coda_tx, _, _ = api.data("GET", "/coda/transactions?per_page=1")
        ogm_match = ((coda_settings or {}).get("ogm_match_enabled") or {})
        ogm_match_val = ogm_match.get("value") if isinstance(ogm_match, dict) else ogm_match
        sim.step("coda endpoints bereikbaar + referentie matchbaar",
                 s1 == 200 and s2 == 200 and s3 == 200 and ogm_valid(ogm)
                 and str(sim.ids["invoice_number"]) != "",
                 f"settings={s1} stats={s2} transactions={s3} ogm_match_enabled={ogm_match_val} "
                 f"kasboekreferentie={sim.ids['invoice_number']} OGM geldig={ogm_valid(ogm)}")

    except RuntimeError as exc:
        sim.findings.append(str(exc))
    except Exception as exc:  # onverwachte fout: rapporteer, cleanup loopt nog
        sim.step("onverwachte fout", False, f"{type(exc).__name__}: {exc}")
        sim.findings.append(f"{type(exc).__name__}: {exc}")

    # 21. Cleanup ---------------------------------------------------------------------
    if args.keep_data:
        sim.step("cleanup overgeslagen (--keep-data)", True, "SIM-data blijft staan")
    else:
        invoice_id = sim.ids.get("invoice_id")
        cleanup_plan = []
        if invoice_id:
            cleanup_plan.append(("betaallink intrekken", "DELETE",
                                 f"/invoices/{invoice_id}/payment-link"))
        for label, key, path in (
                ("planning", "planning_id", "/planning/{}"),
                ("tijdregistratie", "time_entry_id", "/time-entries/{}"),
                ("bestelling", "order_id", "/orders/{}"),
                ("stockitem", "stock_item_id", "/stock/{}"),
                ("leverancier", "supplier_id", "/suppliers/{}"),
                ("werkorder", "workorder_id", "/workorders/{}"),
                ("voertuig", "vehicle_id", "/vehicles/{}"),
                ("klant", "customer_id", "/customers/{}")):
            if sim.ids.get(key):
                cleanup_plan.append((label, "DELETE", path.format(sim.ids[key])))
        for label, method, path in cleanup_plan:
            status, data, payload, _ = api.data(method, path)
            if status in (200, 204):
                outcome = "verwijderd"
            else:
                err = ((payload or {}).get("error") or {}).get("message", "")
                outcome = f"blijft staan (guard HTTP {status}: {err})"
            sim.cleanup.append({"item": label, "path": path, "http": status, "outcome": outcome})
            print(f"  cleanup {label}: HTTP {status} — {outcome}")
        sim.step("cleanup uitgevoerd (guards gerespecteerd)", True,
                 "; ".join(f"{c['item']}={c['outcome']}" for c in sim.cleanup))
        sim.findings.append(
            "Bewust blijven staan (wettelijk/onwijzigbaar, SIM-gemarkeerd): "
            "betaalde factuur, vergrendeld garageregister, kasboekboeking, audit-sporen; "
            "plus guard-beschermde records hierboven.")

    # 22. Seed-baseline verificatie ------------------------------------------------------
    after = sim.snapshot() if api.token else {}
    seed_expected = {"customers": list(range(101, 107)), "vehicles": list(range(101, 108)),
                     "workorders": list(range(101, 107)), "invoices": list(range(101, 104))}
    seed_report = {}
    for name, seed_ids in seed_expected.items():
        present = [i for i in seed_ids if i in after.get(name, {}).get("ids", [])]
        seed_report[name] = {"seed_present": f"{len(present)}/{len(seed_ids)}",
                             "total_before": baseline.get(name, {}).get("total"),
                             "total_after": after.get(name, {}).get("total"),
                             "ids_after": after.get(name, {}).get("ids")}
    baseline_kept = all(set(baseline.get(n, {}).get("ids", [])) <= set(after.get(n, {}).get("ids", []))
                        for n in seed_expected) if baseline else False
    if args.skip_seed_check:
        sim.step("seed-baseline (overgeslagen)", True, json.dumps(
            {k: (v["seed_present"], v["total_before"], v["total_after"]) for k, v in seed_report.items()}))
    else:
        seed_ok = all(v["seed_present"].split("/")[0] == v["seed_present"].split("/")[1]
                      for v in seed_report.values())
        sim.step("seed-baseline intact (6 klanten/7 voertuigen/6 werkorders/3 facturen)",
                 seed_ok and baseline_kept,
                 "; ".join(f"{k}: seed {v['seed_present']}, totaal {v['total_before']}->{v['total_after']}"
                           for k, v in seed_report.items())
                 + f"; pre-existing ids behouden={baseline_kept}")

    failed = [s for s in sim.steps if s["status"] == "FAIL"]
    warned = [s for s in sim.steps if s["status"] == "WARN"]
    summary = {
        "marker": marker,
        "base_url": args.base_url,
        "result": "FAIL" if failed else ("PASS_WITH_WARNINGS" if warned else "PASS"),
        "steps_passed": sum(1 for s in sim.steps if s["status"] == "PASS"),
        "steps_warned": len(warned),
        "steps_failed": len(failed),
        "ids": sim.ids,
        "amounts_eur": sim.amounts,
        "cleanup": sim.cleanup,
        "seed_baseline": seed_report,
        "findings": sim.findings,
        "steps": sim.steps,
    }
    print("\n=== JSON SAMENVATTING ===")
    print(json.dumps(summary, indent=2, ensure_ascii=False))
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
