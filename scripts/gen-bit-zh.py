#!/usr/bin/env python3
"""批量生成「X-Y Bilateral Investment Treaty」类条目的中文译名。

其余特殊条目由人工译名表 curated_manual 提供，最终合并输出 JSON。
"""
import json
import os
import re
import sys

_HERE = os.path.dirname(os.path.abspath(__file__))
COUNTRIES = json.load(
    open(os.path.join(_HERE, "countries_zh.json"), encoding="utf-8")
)

BIT_RE = re.compile(r"^(?P<a>.+?)\s*[-–]\s*(?P<b>[A-Za-z' ]+?)\s+Bilateral Investment Treaty$")
DTA_RE = re.compile(
    r"^double tax(?:ation)? agreement between (?P<a>.+?) and (?P<b>[^0-9]+?)(?:\s+\d{4})?$"
)


def _norm(name: str) -> str:
    name = name.strip()
    name = re.sub(r"^[Tt]he\s+", "", name)
    return name.strip()


def dta_zh(en: str):
    m = DTA_RE.match(en.strip())
    if not m:
        return None
    a, b = _norm(m.group("a")), _norm(m.group("b"))
    if a not in COUNTRIES or b not in COUNTRIES:
        return None
    return f"{COUNTRIES[a]}-{COUNTRIES[b]}避免双重征税协定"


def bit_zh(en: str):
    m = BIT_RE.match(en.strip())
    if not m:
        return None
    a, b = m.group("a").strip(), m.group("b").strip()
    # 去掉前缀修饰
    a = re.sub(r"^The\s+", "", a)
    b = re.sub(r"^The\s+", "", b)
    if a not in COUNTRIES or b not in COUNTRIES:
        return None
    return f"{COUNTRIES[a]}-{COUNTRIES[b]}双边投资条约"


def main():
    src, dst = sys.argv[1], sys.argv[2]
    manual_path = sys.argv[3] if len(sys.argv) > 3 else None
    group = sys.argv[4] if len(sys.argv) > 4 else "events"
    manual = {}
    if manual_path:
        manual = json.load(open(manual_path, encoding="utf-8"))

    rows = json.load(open(src, encoding="utf-8"))
    out = {}
    misses = []
    for qid, en in rows:
        if qid in manual:
            out[qid] = manual[qid]
            continue
        z = bit_zh(en) or dta_zh(en)
        if z:
            out[qid] = z
        else:
            misses.append((qid, en))
    payload = {group: {k: {"zh": v} for k, v in out.items()}}
    json.dump(payload, open(dst, "w", encoding="utf-8"), ensure_ascii=False, indent=2)
    print(f"resolved={len(out)} misses={len(misses)}")
    for qid, en in misses:
        print("MISS", qid, "|", en)


if __name__ == "__main__":
    main()
