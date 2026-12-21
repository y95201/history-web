#!/usr/bin/env python3
"""批量从 Wikidata API 拉取缺口条目的 zhwiki / enwiki sitelink。

输入: /tmp/gaps.tsv, /tmp/gaps_people.tsv, /tmp/gaps_entities.tsv
      (列: id \t external_id \t name/title \t name_en/title_en)
输出: /tmp/sitelinks.json  { "kind:id": {"qid":..., "zh":..., "en":...} }
"""
import json
import os
import sys
import time
import urllib.parse
import urllib.request
from concurrent.futures import ThreadPoolExecutor

API = "https://www.wikidata.org/w/api.php"
UA = "knowledge-fill/1.0 (historical dataset enrichment; contact: local)"
BATCH = 50
OUT = "/tmp/sitelinks.json"

GAP_FILES = [
    ("events", "/tmp/gaps.tsv", 1),
    ("people", "/tmp/gaps_people.tsv", 1),
    ("entities", "/tmp/gaps_entities.tsv", 1),
]


def fetch_batch(ids):
    url = API + "?" + urllib.parse.urlencode({
        "action": "wbgetentities",
        "ids": "|".join(ids),
        "props": "sitelinks",
        "format": "json",
        "maxlag": "5",
    })
    req = urllib.request.Request(url, headers={"User-Agent": UA})
    for attempt in range(5):
        try:
            with urllib.request.urlopen(req, timeout=90) as r:
                return json.load(r).get("entities", {})
        except Exception as e:
            wait = 3 * (attempt + 1)
            print(f"  retry {attempt+1} ({e}) sleep {wait}s", flush=True)
            time.sleep(wait)
    return {}


def main():
    targets = {}   # qid -> list of "kind:id"
    for kind, path, qcol in GAP_FILES:
        if not os.path.exists(path):
            continue
        for line in open(path, encoding="utf-8"):
            parts = line.rstrip("\n").split("\t")
            if len(parts) <= qcol:
                continue
            eid = parts[qcol]
            if not eid.startswith("wikidata:"):
                continue
            q = eid.split(":", 1)[1]
            targets.setdefault(q, []).append(f"{kind}:{parts[0]}")

    qids = sorted(targets)
    print(f"unique QIDs: {len(qids)}", flush=True)
    batches = [qids[i:i+BATCH] for i in range(0, len(qids), BATCH)]
    print(f"batches: {len(batches)}", flush=True)

    results = {}
    done = 0
    with ThreadPoolExecutor(max_workers=4) as ex:
        for ents in ex.map(fetch_batch, batches):
            for q, e in ents.items():
                sl = e.get("sitelinks", {})
                results[q] = {
                    "zh": sl.get("zhwiki", {}).get("title"),
                    "en": sl.get("enwiki", {}).get("title"),
                }
            done += 1
            if done % 20 == 0 or done == len(batches):
                print(f"  {done}/{len(batches)} batches, {len(results)} qids", flush=True)
            time.sleep(0.3)

    json.dump(results, open(OUT, "w", encoding="utf-8"), ensure_ascii=False)
    n_zh = sum(1 for v in results.values() if v["zh"])
    n_en = sum(1 for v in results.values() if v["en"])
    n_both = sum(1 for v in results.values() if v["zh"] and v["en"])
    print(f"DONE -> {OUT}: {len(results)} qids | 有zhwiki {n_zh} | 有enwiki {n_en} | 两者都有 {n_both}")


if __name__ == "__main__":
    main()
