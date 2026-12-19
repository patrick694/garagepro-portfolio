#!/usr/bin/env python3
"""Peppol Schematron + UBL-XSD gate (GP-066/GP-067).

Valideert de door UblInvoiceBuilder gegenereerde sample-UBL's
(tools/generate_ubl_samples.php: elk btw-regime, 21/6/12,
creditnota's) tegen:

1. de officiële UBL 2.1 XSD (OASIS),
2. de officiële CEN EN16931 Schematron (BR-*-regels),
3. de officiële Peppol BIS Billing 3.0 Schematron
   (PEPPOL-EN16931-*-regels, o.a. R002/R003).

Artefacten worden gedownload van de officiële bronnen en tegen een
gepinde SHA-256 gecontroleerd; een gewijzigd artefact laat de gate
falen in plaats van stil andere regels te gebruiken. Bij een nieuwe
Peppol-release: URL's/hashes hier bewust bijwerken en de gate
opnieuw draaien.

Dit is een CI-/ontwikkelgate op fictieve samples. Het bewijst dat de
gegenereerde UBL de gepinde regelsets passeert; het is geen
Access-Point-acceptatie en geen juridische compliance-verklaring.
Echte verzending blijft GP-007 (BLOCKED, Access Point-account).

Vereist: pip install saxonche==13.1.1 lxml==6.2.1, php met
vendor/autoload.php (composer install).

Gebruik: python3 tools/peppol_schematron_gate.py [--keep-artifacts DIR]
Exit 0 = alle samples XSD-geldig en 0 fatale Schematron-fouten.
"""

import argparse
import hashlib
import os
import subprocess
import sys
import tempfile
import urllib.request
import zipfile
import xml.etree.ElementTree as ET
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent

# Gepinde artefacten: (bestandsnaam, URL, SHA-256, omschrijving)
ARTIFACTS = [
    (
        "CEN-EN16931-UBL.sch",
        "https://docs.peppol.eu/poacc/billing/3.0/files/CEN-EN16931-UBL.sch",
        "268d4f7a2688676695e6c69cba6fba69a6802604fee12cb544a6b30ff09555a3",
        "CEN EN16931 Schematron 1.3.16 (2026-04-10) via docs.peppol.eu",
    ),
    (
        "PEPPOL-EN16931-UBL.sch",
        "https://docs.peppol.eu/poacc/billing/3.0/files/PEPPOL-EN16931-UBL.sch",
        "f637444fab75a6da7e5004f94a6de8e71383ef5658dafe6c68925103b17ea148",
        "Peppol BIS Billing 3.0.22 Schematron (2026 October hotfix)",
    ),
    (
        "schxslt-1.10.1.jar",
        "https://repo1.maven.org/maven2/name/dmaus/schxslt/schxslt/1.10.1/schxslt-1.10.1.jar",
        "4f4f21edab7b37f96ad59ae12a344d3510f1092ac46b6d81a4efa0120b73cb58",
        "SchXslt 1.10.1 Schematron-compiler (Maven Central)",
    ),
    (
        "UBL-2.1.zip",
        "https://docs.oasis-open.org/ubl/os-UBL-2.1/UBL-2.1.zip",
        "60b80d76394a8a2add90723ecb8e0e2e9d826775de9749df37a72d60703f86ed",
        "OASIS UBL 2.1 OS schema's",
    ),
]

SVRL_NS = {"svrl": "http://purl.oclc.org/dsdl/svrl"}


def download_pinned(workdir: Path) -> dict:
    cache_dir = os.environ.get("PEPPOL_GATE_CACHE", "")
    paths = {}
    for filename, url, expected_sha, description in ARTIFACTS:
        target = workdir / filename
        cached = Path(cache_dir) / filename if cache_dir else None
        if cached is not None and cached.is_file():
            data = cached.read_bytes()
            if hashlib.sha256(data).hexdigest() == expected_sha:
                print(f"cache    {description} ({filename})")
                target.write_bytes(data)
                paths[filename] = target
                continue
        print(f"download {description}\n  {url}")
        request = urllib.request.Request(url, headers={"User-Agent": "garagepro-peppol-gate"})
        with urllib.request.urlopen(request, timeout=120) as response:
            data = response.read()
        actual_sha = hashlib.sha256(data).hexdigest()
        if actual_sha != expected_sha:
            print(
                f"FOUT: SHA-256 mismatch voor {filename}\n"
                f"  verwacht {expected_sha}\n  gekregen {actual_sha}\n"
                "  Artefact is gewijzigd; pin bewust bij in "
                "tools/peppol_schematron_gate.py na controle.",
                file=sys.stderr,
            )
            sys.exit(1)
        target.write_bytes(data)
        if cached is not None:
            cached.parent.mkdir(parents=True, exist_ok=True)
            cached.write_bytes(data)
        paths[filename] = target
        print(f"  ok sha256 {actual_sha[:16]}... ({len(data)} bytes)")
    return paths


def generate_samples(workdir: Path) -> list:
    samples_dir = workdir / "samples"
    samples_dir.mkdir()
    php = os.environ.get("PHP_BIN", "php")
    result = subprocess.run(
        [php, "tools/generate_ubl_samples.php", str(samples_dir)],
        capture_output=True,
        text=True,
        cwd=ROOT,
    )
    print(result.stdout, end="")
    if result.returncode != 0:
        print(result.stderr, file=sys.stderr)
        print("FOUT: sample-generatie mislukt", file=sys.stderr)
        sys.exit(1)
    samples = sorted(samples_dir.glob("*.xml"))
    if not samples:
        print("FOUT: geen samples gegenereerd", file=sys.stderr)
        sys.exit(1)
    return samples


def xsd_validate(samples: list, ubl_zip: Path, workdir: Path) -> int:
    from lxml import etree

    extract_dir = workdir / "ubl21"
    with zipfile.ZipFile(ubl_zip) as archive:
        for name in archive.namelist():
            if name.startswith("xsd/"):
                archive.extract(name, extract_dir)
    schemas = {
        "Invoice": etree.XMLSchema(
            etree.parse(str(extract_dir / "xsd/maindoc/UBL-Invoice-2.1.xsd"))
        ),
        "CreditNote": etree.XMLSchema(
            etree.parse(str(extract_dir / "xsd/maindoc/UBL-CreditNote-2.1.xsd"))
        ),
    }
    failures = 0
    for sample in samples:
        doc = etree.parse(str(sample))
        root_name = etree.QName(doc.getroot()).localname
        schema = schemas[root_name]
        if schema.validate(doc):
            print(f"XSD ok   {sample.name}")
        else:
            failures += 1
            print(f"XSD FAIL {sample.name}")
            for error in schema.error_log:
                print(f"  {error.message}")
    return failures


def schematron_validate(samples: list, artifacts: dict, workdir: Path) -> int:
    from saxonche import PySaxonProcessor

    schxslt_dir = workdir / "schxslt"
    with zipfile.ZipFile(artifacts["schxslt-1.10.1.jar"]) as archive:
        archive.extractall(schxslt_dir)

    fatal_total = 0
    with PySaxonProcessor(license=False) as proc:
        xslt = proc.new_xslt30_processor()
        compiler = xslt.compile_stylesheet(
            stylesheet_file=str(schxslt_dir / "xslt/2.0/pipeline-for-svrl.xsl")
        )
        for sch_name in ("CEN-EN16931-UBL.sch", "PEPPOL-EN16931-UBL.sch"):
            rules = xslt.compile_stylesheet(
                stylesheet_text=compiler.transform_to_string(
                    source_file=str(artifacts[sch_name])
                )
            )
            for sample in samples:
                svrl = rules.transform_to_string(source_file=str(sample))
                root = ET.fromstring(svrl)
                fails = root.findall(".//svrl:failed-assert", SVRL_NS)
                fatal = [f for f in fails if f.get("flag") == "fatal"]
                warnings = [f for f in fails if f.get("flag") != "fatal"]
                label = f"{sch_name} x {sample.name}"
                if fatal:
                    fatal_total += len(fatal)
                    print(f"SCHEMATRON FAIL {label}: {len(fatal)} fataal")
                    for fail in fatal:
                        text = " ".join("".join(fail.itertext()).split())
                        print(f"  [fatal] {fail.get('id')}: {text[:220]}")
                else:
                    print(f"Schematron ok   {label} (0 fataal, {len(warnings)} waarschuwing)")
                for warning in warnings:
                    text = " ".join("".join(warning.itertext()).split())
                    print(f"  [{warning.get('flag')}] {warning.get('id')}: {text[:220]}")
    return fatal_total


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--keep-artifacts",
        metavar="DIR",
        help="bewaar downloads/samples in DIR in plaats van een tempdir",
    )
    args = parser.parse_args()

    if args.keep_artifacts:
        workdir = Path(args.keep_artifacts)
        workdir.mkdir(parents=True, exist_ok=True)
        return run(workdir)
    with tempfile.TemporaryDirectory(prefix="peppol-gate-") as tmp:
        return run(Path(tmp))


def run(workdir: Path) -> int:
    artifacts = download_pinned(workdir)
    samples = generate_samples(workdir)
    failures = xsd_validate(samples, artifacts["UBL-2.1.zip"], workdir)
    failures += schematron_validate(samples, artifacts, workdir)
    if failures:
        print(f"\nPEPPOL-GATE GEFAALD: {failures} fatale fout(en)", file=sys.stderr)
        return 1
    print(
        f"\nPEPPOL-GATE OK: {len(samples)} samples XSD-geldig, "
        "0 fatale CEN/Peppol-Schematron-fouten (gepinde artefacten)."
    )
    return 0


if __name__ == "__main__":
    sys.exit(main())
