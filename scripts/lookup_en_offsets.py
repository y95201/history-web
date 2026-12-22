#!/usr/bin/env python3
"""在 enwiki multistream 索引中按标题查字节偏移。

输入: /tmp/en_mirror_index.txt (offset:pageid:title)
      /tmp/wanted_titles.txt (每行一个标题)
输出: /tmp/en_title_offset.tsv   title \t offset \t pageid
"""
import os
import re
import sys
WORK = os.environ.get('ENRICH_WORK', '/tmp')

RE = re.compile(r"^(\d+):(\d+):(.*)$")

wanted = set()
for line in open(WORK + "/wanted_titles.txt", encoding="utf-8"):
    t = line.rstrip("\n")
    if t:
        wanted.add(t)

print("wanted:", len(wanted), flush=True)
hits = {}
with open(WORK + "/en_mirror_index.txt", encoding="utf-8", errors="replace") as f:
    for line in f:
        i = line.find(":")
        j = line.find(":", i + 1)
        if i < 0 or j < 0:
            continue
        title = line[j + 1:].rstrip("\n")
        if title in wanted:
            hits[title] = (int(line[:i]), int(line[i + 1:j]))
            if len(hits) == len(wanted):
                break

with open(WORK + "/en_title_offset.tsv", "w", encoding="utf-8") as out:
    for t, (off, pid) in hits.items():
        out.write(f"{t}\t{off}\t{pid}\n")
print(f"hits: {len(hits)}/{len(wanted)} -> /tmp/en_title_offset.tsv")
