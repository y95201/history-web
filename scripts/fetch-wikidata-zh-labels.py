#!/usr/bin/env python3
"""从 QLever 上的 Wikidata 镜像批量拉取中文标签。

背景：Wikidata / 维基百科直连不通，但 qlever.dev 提供完整的 Wikidata SPARQL
镜像，可查询多语言标签。本脚本用于把事件、人物、政权等实体的中文标签拉下来，
合并进 database/data/labels/zh_labels.json，供 history:zh-labels 命令回填标题。

用法：
    python3 scripts/fetch-wikidata-zh-labels.py [--input=/tmp/qids.json]
                                          [--output=database/data/labels/zh_labels.json]
                                          [--batch=200] [--dry-run]
"""

import argparse
import json
import os
import sys
import time
import urllib.parse
import urllib.request

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
ENDPOINT = "https://qlever.dev/api/wikidata"

PREFIXES = (
    "PREFIX wd: <http://www.wikidata.org/entity/> "
    "PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#> "
)

# 语言优先级：越靠前越优先（简体 > 通用中文 > 繁体）
LANG_PRIORITY = ["zh-cn", "zh-hans", "zh-sg", "zh", "zh-hant", "zh-tw", "zh-hk", "zh-mo"]
LANG_FILTER = ",".join('"%s"' % lang for lang in LANG_PRIORITY)


def query(qids, timeout=90):
    values = " ".join("wd:" + q for q in qids)
    sparql = (
        PREFIXES
        + "SELECT ?id ?l WHERE { VALUES ?id { %s } ?id rdfs:label ?l . "
        % values
        + 'FILTER(lang(?l) IN (%s)) }' % LANG_FILTER
    )
    url = ENDPOINT + "?" + urllib.parse.urlencode({"query": sparql, "format": "json"})
    req = urllib.request.Request(url, headers={"Accept": "application/json"})
    with urllib.request.urlopen(req, timeout=timeout) as resp:
        return json.loads(resp.read().decode("utf-8"))


def pick_label(candidates):
    """同一实体可能有多个中文语言变体，按优先级取最合适的一个。"""
    for lang in LANG_PRIORITY:
        if lang in candidates:
            return candidates[lang]
    return None


def simplify(text):
    """繁体转简体（opencc 可选，缺失时原样返回）。"""
    if not text:
        return text
    try:
        import opencc  # type: ignore

        if not getattr(simplify, "_cc", None):
            simplify._cc = opencc.OpenCC("t2s")
        return simplify._cc.convert(text)
    except Exception:
        return text


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--input", default="/tmp/qids.json", help="待查询的 QID 列表 JSON 数组")
    ap.add_argument("--output", default="database/data/labels/wikidata_zh_labels.json")
    ap.add_argument("--batch", type=int, default=200)
    ap.add_argument("--dry-run", action="store_true")
    ap.add_argument("--sleep", type=float, default=0.4, help="批次间隔秒数")
    args = ap.parse_args()

    with open(args.input, encoding="utf-8") as fh:
        qids = [q for q in json.load(fh) if q]

    # 合并同目录下已有的抓取结果，便于增量补跑
    out_path = args.output
    if not os.path.isabs(out_path):
        out_path = os.path.join(ROOT, out_path)

    flat = {}
    if os.path.isfile(out_path):
        with open(out_path, encoding="utf-8") as fh:
            flat = json.load(fh)

    found = 0
    failed = 0
    total_batches = (len(qids) + args.batch - 1) // args.batch

    for i in range(0, len(qids), args.batch):
        chunk = qids[i:i + args.batch]
        for attempt in range(3):
            try:
                data = query(chunk)
                break
            except Exception as exc:  # 网络抖动重试
                print("  ! 第 %d 次重试（%s）" % (attempt + 1, exc), file=sys.stderr)
                time.sleep(2 + attempt * 3)
        else:
            failed += 1
            print("  x 批次失败：%s" % chunk[:3], file=sys.stderr)
            continue

        candidates = {}
        for binding in data.get("results", {}).get("bindings", []):
            qid = binding["id"]["value"].rsplit("/", 1)[-1]
            lang = binding["l"].get("xml:lang", "")
            candidates.setdefault(qid, {})[lang] = binding["l"]["value"]

        for qid, cands in candidates.items():
            zh = pick_label(cands)
            if not zh:
                continue
            found += 1
            prev = flat.get(qid) or {}
            flat[qid] = {
                "zh": simplify(zh),
                "zh_raw": zh,
                "en": prev.get("en"),
                "lang": zh and next((l for l in LANG_PRIORITY if l in cands), ""),
                "source": "qlever/wikidata",
            }

        done = min(i + args.batch, len(qids))
        print("  进度 %d/%d（累计命中 %d）" % (done, len(qids), found), flush=True)
        time.sleep(args.sleep)

    # 回写为扁平结构：QID -> {zh, en, lang, source}
    print("\n查询完成：共 %d 个 QID，命中中文标签 %d 个，失败批次 %d" % (len(qids), found, failed))

    if args.dry_run:
        print("dry-run：未写入文件")
        return

    with open(out_path, "w", encoding="utf-8") as fh:
        json.dump(flat, fh, ensure_ascii=False, indent=2)
    print("已写入：%s（累计条目 %d）" % (out_path, len(flat)))


if __name__ == "__main__":
    main()
