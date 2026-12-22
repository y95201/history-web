#!/usr/bin/env python3
"""为指定 QID 列表抓取 Wikidata 元数据（标签/描述/结构化声明）。

用于「线上独有、本地没有」的记录：这类记录不在本地缺口清单里，
只能按线上自己的 QID 去维基取元数据。

用法:
  python3 scripts/fetch_wikidata_meta_by_qid.py --qids-file <file> --out <json>
输出: {QID: {label_zh, label_en, desc_zh, desc_en, claims: {...}}}
"""
import argparse
import json
import os
import re
import time
import urllib.parse
import urllib.request

UA = 'myapp-history-enrich/1.0 (batch wikidata metadata)'
API = 'https://www.wikidata.org/w/api.php'

PROPS = ('P585', 'P31', 'P17', 'P361', 'P125', 'P580', 'P582', 'P710',
         'P1343', 'P527', 'P2044', 'P1365')
TIME_RE = re.compile(r'^([+-])(\d{4,})-(\d{2})-(\d{2})')


def fetch_batch(qids):
    url = (f'{API}?action=wbgetentities&ids={"|".join(qids)}'
           f'&props=labels|descriptions|claims&languages=zh|zh-hans|en&format=json')
    req = urllib.request.Request(url, headers={'User-Agent': UA})
    with urllib.request.urlopen(req, timeout=90) as r:
        return json.loads(r.read().decode('utf-8'))


def val_of(snak):
    dv = snak.get('datavalue', {}).get('value')
    if isinstance(dv, dict):
        if 'time' in dv:
            return {'k': 'time', 'v': dv['time']}
        if 'id' in dv:
            return {'k': 'entity', 'v': dv['id']}
        if 'text' in dv:
            return {'k': 'text', 'v': dv['text']}
    if isinstance(dv, str):
        return {'k': 'text', 'v': dv}
    return None


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--qids-file', required=True)
    ap.add_argument('--out', required=True)
    a = ap.parse_args()

    qids = []
    for line in open(a.qids_file, encoding='utf-8'):
        line = line.strip()
        if line.startswith('wikidata:'):
            line = line.split(':', 1)[1]
        if re.fullmatch(r'Q\d+', line):
            qids.append(line)
    qids = sorted(set(qids))
    print(f'目标 QID: {len(qids)}')

    out = {}
    for i in range(0, len(qids), 10):
        chunk = qids[i:i + 10]
        for attempt in range(6):
            try:
                data = fetch_batch(chunk)
                break
            except Exception as e:
                print(f'  重试 {attempt + 1}: {e}', flush=True)
                time.sleep(4 * (attempt + 1))
        else:
            print('  放弃:', chunk, flush=True)
            continue
        for qid, ent in (data.get('entities') or {}).items():
            labs = ent.get('labels', {}) or {}
            descs = ent.get('descriptions', {}) or {}
            zh_lab = (labs.get('zh-hans') or labs.get('zh') or {}).get('value')
            claims = {}
            for pid, cl in (ent.get('claims') or {}).items():
                if pid not in PROPS:
                    continue
                vals = []
                for c in cl[:4]:
                    v = val_of(c.get('mainsnak', {}))
                    if v:
                        vals.append(v)
                if vals:
                    claims[pid] = vals
            out[qid] = {
                'label_zh': zh_lab,
                'label_en': (labs.get('en') or {}).get('value'),
                'desc_zh': ((descs.get('zh-hans') or descs.get('zh')) or {}).get('value'),
                'desc_en': (descs.get('en') or {}).get('value'),
                'claims': claims,
            }
        print(f'  已取 {len(out)}/{len(qids)}', flush=True)
        time.sleep(1.2)

    json.dump(out, open(a.out, 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    print('->', a.out, f'({len(out)} 条)')


if __name__ == '__main__':
    main()
