#!/usr/bin/env python3
"""从 zhwiki dump 表中提取映射关系。

产出：
  /tmp/zh_qid_title.tsv   QID -> zhwiki 标题        (page_props + multistream index)
  /tmp/zh_en_title.tsv    enwiki 标题 -> zhwiki 标题 (langlinks + multistream index)
  /tmp/zh_page_index.tsv  zhwiki 标题 -> offset     (multistream index)

用法:
  python3 scripts/parse_zhwiki_dump.py --stage index
  python3 scripts/parse_zhwiki_dump.py --stage props
  python3 scripts/parse_zhwiki_dump.py --stage langlinks
"""
import argparse
import gzip
import io
import os
import re
import sys
from collections import defaultdict

TMP = "/tmp"

# langlinks: (ll_from, 'll_lang', 'll_title')
RE_LL = re.compile(r"^\((\d+),'((?:[^'\\]|\\.)*)','((?:[^'\\]|\\.)*)'\)")

# page_props: (pp_page, pp_propname, pp_value, ...)
RE_PP = re.compile(r"^\((\d+),'([^']*)','([^']*)'")

# multistream index: offset:pageid:title
RE_IDX = re.compile(r"^(\d+):(\d+):(.*)$")


def unescape_sql(s: str) -> str:
    out = []
    i = 0
    while i < len(s):
        c = s[i]
        if c == "\\" and i + 1 < len(s):
            nxt = s[i + 1]
            mapping = {"n": "\n", "t": "\t", "r": "\r", "\\": "\\", "'": "'", '"': '"', "0": "\0"}
            if nxt in mapping:
                out.append(mapping[nxt])
                i += 2
                continue
        out.append(c)
        i += 1
    return "".join(out)


def stage_index(path: str) -> None:
    """multistream index -> pageid -> (offset, title)"""
    out = open(os.path.join(TMP, "zh_pageid_offset.tsv"), "w", encoding="utf-8")
    n = 0
    dec = bz2_open(path)
    for raw in dec:
        line = raw.decode("utf-8", "replace").rstrip("\n")
        if not line:
            continue
        m = RE_IDX.match(line)
        if not m:
            continue
        off, pid, title = int(m.group(1)), int(m.group(2)), m.group(3)
        out.write(f"{pid}\t{off}\t{title}\n")
        n += 1
    out.close()
    print(f"[index] {n} pages -> /tmp/zh_pageid_offset.tsv")


def bz2_open(path):
    import bz2
    with bz2.open(path, "rb") as f:
        for line in f:
            yield line


def stage_props(path: str) -> None:
    """page_props -> pageid -> wikibase_item QID"""
    out = open(os.path.join(TMP, "zh_pageid_qid.tsv"), "w", encoding="utf-8")
    n = 0
    with gzip.open(path, "rt", encoding="utf-8", errors="replace") as f:
        in_insert = False
        for line in f:
            if line.startswith("INSERT INTO `page_props`"):
                in_insert = True
                continue
            if in_insert and line.startswith("("):
                m = RE_PP.match(line.rstrip().rstrip(",;"))
                if not m:
                    continue
                pid, prop, val = m.group(1), m.group(2), m.group(3)
                if prop != "wikibase_item":
                    continue
                if not val.startswith("Q"):
                    continue
                out.write(f"{pid}\t{val}\n")
                n += 1
    out.close()
    print(f"[props] {n} pageid->QID -> /tmp/zh_pageid_qid.tsv")


def stage_langlinks(path: str) -> None:
    """langlinks -> (pageid, en_title)"""
    out = open(os.path.join(TMP, "zh_pageid_en.tsv"), "w", encoding="utf-8")
    n = 0
    with gzip.open(path, "rt", encoding="utf-8", errors="replace") as f:
        for line in f:
            if not line.startswith("("):
                continue
            m = RE_LL.match(line.rstrip().rstrip(",;"))
            if not m:
                continue
            pid, lang, title = m.group(1), m.group(2), m.group(3)
            if lang != "en":
                continue
            out.write(f"{pid}\t{unescape_sql(title)}\n")
            n += 1
    out.close()
    print(f"[langlinks] {n} en sitelinks -> /tmp/zh_pageid_en.tsv")


def stage_join() -> None:
    """把三张中间表合并成 QID->zh_title / en_title->zh_title / title->offset"""
    page_off = {}
    with open(os.path.join(TMP, "zh_pageid_offset.tsv"), encoding="utf-8") as f:
        for line in f:
            pid, off, title = line.rstrip("\n").split("\t", 2)
            page_off[pid] = (int(off), title)

    qid_title = {}
    with open(os.path.join(TMP, "zh_pageid_qid.tsv"), encoding="utf-8") as f:
        for line in f:
            pid, qid = line.rstrip("\n").split("\t")
            if pid in page_off:
                qid_title[qid] = page_off[pid][1]
    with open(os.path.join(TMP, "zh_qid_title.tsv"), "w", encoding="utf-8") as f:
        for q, t in qid_title.items():
            f.write(f"{q}\t{t}\n")
    print(f"[join] QID->zh_title: {len(qid_title)}")

    en_title = {}
    with open(os.path.join(TMP, "zh_pageid_en.tsv"), encoding="utf-8") as f:
        for line in f:
            pid, en = line.rstrip("\n").split("\t", 1)
            if pid in page_off:
                en_title[en] = page_off[pid][1]
    with open(os.path.join(TMP, "zh_en_title.tsv"), "w", encoding="utf-8") as f:
        for en, zh in en_title.items():
            f.write(f"{en}\t{zh}\n")
    print(f"[join] en_title->zh_title: {len(en_title)}")

    with open(os.path.join(TMP, "zh_title_offset.tsv"), "w", encoding="utf-8") as f:
        for pid, (off, title) in page_off.items():
            f.write(f"{title}\t{off}\n")
    print(f"[join] title->offset: {len(page_off)}")


if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("--stage", required=True,
                    choices=["index", "props", "langlinks", "join"])
    ap.add_argument("--file", default="")
    a = ap.parse_args()
    if a.stage == "index":
        stage_index(a.file or os.path.join(TMP, "zh_mirror_index.txt.bz2"))
    elif a.stage == "props":
        stage_props(a.file or os.path.join(TMP, "zh_page_props.sql.gz"))
    elif a.stage == "langlinks":
        stage_langlinks(a.file or os.path.join(TMP, "zh_langlinks_mirror.sql.gz"))
    else:
        stage_join()
