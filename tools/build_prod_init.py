#!/usr/bin/env python3
"""Genereer database/prod_init.sql uit database/docker_init.sql (GP-001).

docker_init.sql blijft de dev/demo-init (schema + referentiedata +
fictieve demo-seed). Productie mag die seed nooit krijgen, dus staan
de demo-blokken in docker_init.sql tussen GP_DEMO_SEED_BEGIN/END-
markers en verwijdert dit script ze voor prod_init.sql. Zo is er één
schema-bron en kan productie niet stil meegroeien met demo-data.

Gebruik:
  python3 tools/build_prod_init.py           # schrijf prod_init.sql
  python3 tools/build_prod_init.py --check   # exit 1 bij drift

ProdInitSeedFreeTest bewaakt dezelfde invariant in CI (PHPUnit),
zodat een vergeten regeneratie de build breekt in plaats van
demo-data naar een echte installatie te lekken.
"""

import pathlib
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
SOURCE = ROOT / "database" / "docker_init.sql"
TARGET = ROOT / "database" / "prod_init.sql"

BEGIN = "-- GP_DEMO_SEED_BEGIN"
END = "-- GP_DEMO_SEED_END"

HEADER = """-- GaragePro productie-init (GP-001): seed-vrij schema.
-- GEGENEREERD uit database/docker_init.sql door
-- tools/build_prod_init.py — niet met de hand bewerken.
-- Bevat alleen schema + noodzakelijke referentiedata
-- (status_definitions, coda_settings, settings-singletons,
-- schema_migrations-markers):
-- geen demo-klanten/voertuigen/werkorders/facturen en geen
-- demo-admin. De eerste admin maakt de operator met
-- bin/create-admin.php (must-change bij eerste login).
-- Zie docs/SECURITY.md "Production deployment".

"""


def build(source_text: str) -> str:
    lines = source_text.splitlines(keepends=True)
    kept: list[str] = []
    skipping = False
    blocks = 0
    for line in lines:
        if line.startswith(BEGIN):
            if skipping:
                raise SystemExit("geneste GP_DEMO_SEED_BEGIN in docker_init.sql")
            skipping = True
            blocks += 1
            continue
        if line.startswith(END):
            if not skipping:
                raise SystemExit("GP_DEMO_SEED_END zonder BEGIN in docker_init.sql")
            skipping = False
            continue
        if not skipping:
            kept.append(line)
    if skipping:
        raise SystemExit("GP_DEMO_SEED_BEGIN zonder END in docker_init.sql")
    if blocks == 0:
        raise SystemExit("geen GP_DEMO_SEED-blokken gevonden; markers weg?")
    return HEADER + "".join(kept)


def main() -> int:
    generated = build(SOURCE.read_text(encoding="utf-8"))
    if "--check" in sys.argv[1:]:
        current = TARGET.read_text(encoding="utf-8") if TARGET.exists() else ""
        if current != generated:
            print(
                "prod_init.sql wijkt af van docker_init.sql; "
                "draai: python3 tools/build_prod_init.py",
                file=sys.stderr,
            )
            return 1
        print("prod_init.sql is actueel")
        return 0
    TARGET.write_text(generated, encoding="utf-8")
    print(f"geschreven: {TARGET} ({len(generated.splitlines())} regels)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
