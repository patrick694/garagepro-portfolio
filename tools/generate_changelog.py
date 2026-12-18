#!/usr/bin/env python3
"""Genereer een changelog-sectie uit conventional commits.

Voorbeelden:
    python3 tools/generate_changelog.py                  # hele historie
    python3 tools/generate_changelog.py --from v1.0.9    # sinds een tag/ref
    python3 tools/generate_changelog.py --from v1.0.9 --to HEAD \\
        --title "v1.1.0" --output CHANGELOG.md

Commits die de conventie niet volgen (oude historie) komen onder
"Overig" terecht in plaats van te verdwijnen. Merge-commits worden
overgeslagen. Het script schrijft alleen naar stdout of --output en
raakt de git-historie nooit aan.
"""
import argparse
import datetime
import re
import subprocess
import sys

SECTIONS = [
    ("feat", "Nieuw"),
    ("fix", "Opgelost"),
    ("perf", "Prestaties"),
    ("refactor", "Refactor"),
    ("docs", "Documentatie"),
    ("test", "Tests"),
    ("ci", "CI"),
    ("build", "Build"),
    ("chore", "Onderhoud"),
    ("style", "Stijl"),
    ("revert", "Teruggedraaid"),
]
PATTERN = re.compile(
    r"^(?P<type>[a-z]+)(?:\((?P<scope>[a-z0-9][a-z0-9_-]*)\))?"
    r"(?P<breaking>!)?: (?P<subject>.+)$"
)


def commits(rev_range: str) -> list[tuple[str, str, str]]:
    """(hash, onderwerp, body) per niet-merge commit, nieuwste eerst."""
    out = subprocess.run(
        ["git", "log", "--no-merges", "--format=%h%x09%s%x09%b%x1e", rev_range],
        capture_output=True, text=True, check=False,
    )
    if out.returncode != 0:
        print(f"fout: range {rev_range!r} niet leesbaar:\n{out.stderr}",
              file=sys.stderr)
        raise SystemExit(1)
    result = []
    for record in out.stdout.split("\x1e"):
        record = record.strip("\n")
        if not record.strip():
            continue
        parts = record.split("\t", 2)
        commit_hash = parts[0].strip()
        subject = parts[1].strip() if len(parts) > 1 else ""
        body = parts[2] if len(parts) > 2 else ""
        result.append((commit_hash, subject, body))
    return result


def render(items: list[tuple[str, str, str]], title: str) -> str:
    grouped: dict[str, list[str]] = {key: [] for key, _ in SECTIONS}
    breaking: list[str] = []
    other: list[str] = []
    for commit_hash, subject, body in items:
        match = PATTERN.match(subject)
        if match is None or match.group("type") not in grouped:
            other.append(f"- {subject} ({commit_hash})")
            continue
        scope = f"**{match.group('scope')}:** " if match.group("scope") else ""
        line = f"- {scope}{match.group('subject')} ({commit_hash})"
        grouped[match.group("type")].append(line)
        if match.group("breaking") or "BREAKING CHANGE:" in body:
            breaking.append(line)

    lines = [f"## {title}", ""]
    if breaking:
        lines += ["### ⚠️ Breaking changes", "", *breaking, ""]
    for key, heading in SECTIONS:
        if grouped[key]:
            lines += [f"### {heading}", "", *grouped[key], ""]
    if other:
        lines += ["### Overig", "", *other, ""]
    if len(lines) == 2:
        lines += ["_Geen commits in deze range._", ""]
    return "\n".join(lines).rstrip() + "\n"


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--from", dest="from_ref", default=None,
                        help="start-ref (exclusief), bv. een tag v1.0.9")
    parser.add_argument("--to", dest="to_ref", default="HEAD",
                        help="eind-ref (inclusief), default HEAD")
    parser.add_argument("--title", default=None,
                        help="sectietitel, default 'Unreleased — <datum>'")
    parser.add_argument("--output", default=None,
                        help="schrijf naar dit bestand in plaats van stdout")
    args = parser.parse_args()

    rev_range = f"{args.from_ref}..{args.to_ref}" if args.from_ref else args.to_ref
    title = args.title or f"Unreleased — {datetime.date.today().isoformat()}"
    text = render(commits(rev_range), title)
    if args.output:
        with open(args.output, "w", encoding="utf-8") as fh:
            fh.write(text)
        print(f"geschreven naar {args.output}")
    else:
        sys.stdout.write(text)
    return 0


if __name__ == "__main__":
    sys.exit(main())
