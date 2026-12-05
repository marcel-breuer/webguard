#!/usr/bin/env python3
"""Reject new or increased PHPStan baseline entries while allowing reductions.

Entries are keyed by (message, identifier, path). An entry that exists only in the
head baseline, or whose count is higher than in the base baseline, counts as growth.
A changed message or path therefore shows up as a new entry and is rejected; removed
entries and lowered counts are accepted.
"""

import re
import sys
from collections import defaultdict
from pathlib import Path

ENTRY_SEPARATOR = re.compile(r"(?m)^[ \t]*-[ \t]*$")
FIELD_PATTERNS = {
    "message": re.compile(r"(?m)^[ \t]*(?:message|rawMessage):[ \t]*(.+?)[ \t]*$"),
    "identifier": re.compile(r"(?m)^[ \t]*identifier:[ \t]*(.+?)[ \t]*$"),
    "count": re.compile(r"(?m)^[ \t]*count:[ \t]*(\d+)[ \t]*$"),
    "path": re.compile(r"(?m)^[ \t]*path:[ \t]*(.+?)[ \t]*$"),
}

Key = tuple[str, str, str]


def entries(path: Path) -> dict[Key, int]:
    text = path.read_text(encoding="utf-8")
    if "ignoreErrors:" not in text:
        if text.strip() and not re.search(r"(?m)^parameters:\s*$", text):
            raise ValueError(f"Unrecognised PHPStan baseline format in {path}")
        return {}

    result: dict[Key, int] = defaultdict(int)
    for block in ENTRY_SEPARATOR.split(text.split("ignoreErrors:", 1)[1])[1:]:
        fields = {name: pattern.search(block) for name, pattern in FIELD_PATTERNS.items()}
        if not (fields["message"] and fields["path"]):
            raise ValueError(f"Malformed PHPStan baseline entry in {path}:\n{block.strip()}")
        key = (
            fields["message"].group(1),
            fields["identifier"].group(1) if fields["identifier"] else "",
            fields["path"].group(1),
        )
        result[key] += int(fields["count"].group(1)) if fields["count"] else 1
    return dict(result)


def main() -> int:
    if len(sys.argv) != 3:
        print("Usage: check-phpstan-baseline.py BASELINE_BASE BASELINE_HEAD", file=sys.stderr)
        return 2

    try:
        base = entries(Path(sys.argv[1]))
        head = entries(Path(sys.argv[2]))
    except (OSError, ValueError) as error:
        print(f"Cannot read PHPStan baseline: {error}", file=sys.stderr)
        return 2

    growth = [(key, base.get(key, 0), count) for key, count in head.items() if count > base.get(key, 0)]
    if growth:
        print("PHPStan baseline may only shrink. Fix these findings instead of baselining them:", file=sys.stderr)
        for (message, identifier, source), old_count, new_count in sorted(growth, key=lambda item: item[0][2]):
            print(f"  {source} [{identifier or 'no identifier'}] count {old_count} -> {new_count}: {message}", file=sys.stderr)
        return 1

    print(f"PHPStan baseline did not grow ({sum(base.values())} -> {sum(head.values())} ignored errors).")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
