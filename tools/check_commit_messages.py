#!/usr/bin/env python3
"""Valideer commit-onderwerpen tegen de GaragePro commit-conventie.

Conventie (zie CONTRIBUTING.md):
    type(scope): onderwerp            (max 72 tekens, geen punt aan het einde)
    type: onderwerp                    (scope optioneel)
    type(scope)!: onderwerp            (breaking change)

Gebruik:
    # Eén bericht (commit-msg hook):
    python3 tools/check_commit_messages.py --message-file .git/COMMIT_EDITMSG

    # Alle commits in een range (CI op een PR / lokaal vóór push):
    python3 tools/check_commit_messages.py --range origin/main..HEAD

    # Alleen waarschuwen, nooit falen (CI op push: historie niet breken):
    python3 tools/check_commit_messages.py --range <before>..<sha> --warn

Merge-, revert- en fixup/squash-commits zijn vrijgesteld: die maakt git
zelf aan en herschrijven helpt niemand. Exitcode 1 bij overtredingen
(zonder --warn), anders 0.
"""
import argparse
import re
import subprocess
import sys

TYPES = (
    "feat", "fix", "docs", "perf", "refactor", "test",
    "ci", "build", "chore", "style", "revert",
)
MAX_SUBJECT = 72
PATTERN = re.compile(
    r"^(?P<type>" + "|".join(TYPES) + r")"
    r"(?:\((?P<scope>[a-z0-9][a-z0-9_-]*)\))?"
    r"(?P<breaking>!)?: (?P<subject>\S.*)$"
)
EXEMPT = re.compile(r"^(Merge |Revert |fixup! |squash! |amend! )")


def validate_subject(subject: str) -> list[str]:
    """Geef de lijst overtredingen voor één commit-onderwerp (leeg = ok)."""
    subject = subject.strip()
    if not subject:
        return ["leeg onderwerp"]
    if EXEMPT.match(subject):
        return []
    errors = []
    if len(subject) > MAX_SUBJECT:
        errors.append(f"onderwerp is {len(subject)} tekens (max {MAX_SUBJECT})")
    match = PATTERN.match(subject)
    if match is None:
        errors.append(
            "formaat moet 'type(scope): onderwerp' zijn met type in "
            + ", ".join(TYPES)
        )
        return errors
    if match.group("subject").endswith("."):
        errors.append("geen punt aan het einde van het onderwerp")
    return errors


def subjects_in_range(rev_range: str) -> list[tuple[str, str]]:
    """(hash, onderwerp) voor elke niet-merge commit in de range."""
    out = subprocess.run(
        ["git", "log", "--no-merges", "--format=%h%x09%s", rev_range],
        capture_output=True, text=True, check=False,
    )
    if out.returncode != 0:
        # Onbekende range (bv. eerste push, force-push): niets te
        # valideren in plaats van de hele CI te laten falen.
        print(f"waarschuwing: range {rev_range!r} niet leesbaar, overgeslagen",
              file=sys.stderr)
        return []
    pairs = []
    for line in out.stdout.splitlines():
        if "\t" in line:
            commit_hash, subject = line.split("\t", 1)
            pairs.append((commit_hash, subject))
    return pairs


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--message-file", help="bestand met één commit-bericht")
    parser.add_argument("--range", dest="rev_range",
                        help="git-range, bv. origin/main..HEAD")
    parser.add_argument("--warn", action="store_true",
                        help="alleen waarschuwen, exitcode altijd 0")
    args = parser.parse_args()

    if bool(args.message_file) == bool(args.rev_range):
        parser.error("geef precies één van --message-file of --range")

    if args.message_file:
        with open(args.message_file, encoding="utf-8", errors="replace") as fh:
            lines = [ln for ln in fh.read().splitlines()
                     if ln.strip() and not ln.startswith("#")]
        items = [("bericht", lines[0] if lines else "")]
    else:
        items = subjects_in_range(args.rev_range)

    failures = 0
    for commit_hash, subject in items:
        for error in validate_subject(subject):
            failures += 1
            print(f"{commit_hash}: {error}\n    {subject}")
    if failures:
        print(f"\n{failures} overtreding(en). Zie CONTRIBUTING.md "
              "voor de commit-conventie.")
        return 0 if args.warn else 1
    print(f"OK: {len(items)} commit-onderwerp(en) voldoen aan de conventie.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
