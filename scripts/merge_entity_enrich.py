#!/usr/bin/env python3
"""把政权富化载荷合并进主部署载荷。

主载荷里的政权描述部分是「类型标签/占位符」（如「南美洲国家」「XX 政权时期。」），
虽然非空但详情页读起来等于没内容。本脚本用富化载荷（zhwiki 正文 / 英文正文+翻译 /
Wikidata 元数据）覆盖同 QID、同名称的条目。

用法:
  python3 scripts/merge_entity_enrich.py \
      --base database/data/zhwiki/fill-deploy.json \
      --enrich database/data/zhwiki/fill-entities.json \
      --out database/data/zhwiki/fill-deploy.json
"""
import argparse
import json
import os
import re


def norm(s):
    return re.sub(r'\s+', '', (s or '')).strip().lower()


def key_of(entry):
    """去重键：QID 优先，其次名称。

    注意：external_id 只有在是 QID（wikidata:Qxxx）时才是稳定跨库键；
    自定义 slug（如 ottoman_empire）两库可能不一致，混用会造成同名条目
    重复出现，所以 slug 走名称键。
    """
    eid = (entry.get('external_id') or '').strip()
    if eid.lower().startswith('wikidata:'):
        return ('e', eid.lower())
    return ('n', norm(entry.get('name') or entry.get('title')))


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--base', required=True)
    ap.add_argument('--enrich', required=True)
    ap.add_argument('--out', required=True)
    ap.add_argument('--slug-extra', default='', help='slug 类政权的富化版本（从库里导出）')
    args = ap.parse_args()

    base = json.load(open(args.base, encoding='utf-8'))
    enrich = json.load(open(args.enrich, encoding='utf-8'))

    slug_extra = []
    if args.slug_extra and os.path.exists(args.slug_extra):
        slug_extra = json.load(open(args.slug_extra, encoding='utf-8'))

    ents = base.get('entities', [])
    idx = {}
    for i, e in enumerate(ents):
        idx[key_of(e)] = i

    replaced = 0
    appended = 0
    slug_replaced = 0
    for e in enrich.get('entities', []):
        k = key_of(e)
        if k in idx:
            i = idx[k]
            old = ents[i]
            # 保留主载荷里的匹配键字段，只换正文
            merged = dict(old)
            merged['summary'] = e.get('summary') or old.get('summary')
            merged['detail'] = e.get('detail')
            if e.get('external_id'):
                merged['external_id'] = e['external_id']
            if e.get('name'):
                merged['name'] = e['name']
            ents[i] = merged
            replaced += 1
        else:
            new = {k2: v for k2, v in e.items() if k2 != '_source'}
            ents.append(new)
            idx[k] = len(ents) - 1
            appended += 1

    # slug 类政权（external_id 是自定义 slug 而非 QID）：本地库已富化，
    # 但主载荷里存的还是旧短句，这里用库里的富化版本补进去。
    for e in slug_extra:
        k = key_of(e)
        if k in idx:
            i = idx[k]
            if len(ents[i].get('detail') or '') < len(e.get('detail') or ''):
                ents[i]['detail'] = e['detail']
                if e.get('summary'):
                    ents[i]['summary'] = e['summary']
                slug_replaced += 1
        else:
            ents.append({'external_id': e.get('external_id'), 'name': e.get('name'),
                         'title': e.get('name'), 'summary': e.get('summary'),
                         'detail': e.get('detail')})
            idx[k] = len(ents) - 1
            appended += 1

    base['entities'] = ents
    with open(args.out, 'w', encoding='utf-8') as f:
        json.dump(base, f, ensure_ascii=False, indent=1)

    print(f'政权条目：覆盖 {replaced} + slug 补正文 {slug_replaced} + 新增 {appended} = {len(ents)}')


if __name__ == '__main__':
    main()
