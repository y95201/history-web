#!/usr/bin/env python3
"""为政权表（political_entities）装配富化载荷。

背景：线上 political_entities 的 description 有两类薄内容——
  1) 占位符「XXX 政权时期。」
  2) 类型标签「南美洲国家」「东亚国家」「历史政权」
它们虽然非空，但详情页读起来等于没内容。本脚本按四级取源补齐：

  A. 中文维基条目正文（zhwiki）
  B. 英文维基条目正文 + 离线翻译（enwiki + MT）
  C. Wikidata 结构化元数据（标注未核验）
  D. 库内结构化字段兜底

输出与 fill-deploy.json 同构：{events, people, entities, works}，
其中 entities 为富化后的政权条目（带 external_id(QID) 匹配键）。
"""
import argparse
import glob
import json
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import wiki_disambig  # noqa: E402

WORK = os.environ.get('ENRICH_WORK', '/tmp')

RE_EMPTY_BR = re.compile(r'[（(][，,；;、：:\s]*[）)]')
RE_BRACE = re.compile(r'\{\{|\}\}')


def load_json(path, default=None):
    if not os.path.exists(path):
        return default if default is not None else {}
    with open(path, encoding='utf-8') as f:
        return json.load(f)


def load_jsonl(path):
    out = []
    if not os.path.exists(path):
        return out
    with open(path, encoding='utf-8') as f:
        for line in f:
            line = line.strip()
            if not line:
                continue
            try:
                out.append(json.loads(line))
            except Exception:
                continue
    return out


def clean_zh(text: str) -> str:
    """清理正文里的模板残渣与空括号。"""
    if not text:
        return ''
    t = text
    t = RE_BRACE.sub('', t)
    # 译文里会出现嵌套的「（（））」，单次替换只能吃掉内层，所以要循环到稳定
    for _ in range(4):
        t2 = RE_EMPTY_BR.sub('', t)
        if t2 == t:
            break
        t = t2
    t = re.sub(r'\s+', '', t)
    # 空尾巴：维基正文里列表/表格被剥离后会留下「都來自納瓦特爾語：。」这种断头句
    t = re.sub(r'[：:][，,、；;]?', '', t)
    t = re.sub(r'[：:]\s*[。；]', '。', t)
    return t.strip()


def is_garbled(text: str) -> bool:
    """判断正文是否为模板抽取失败产生的垃圾片段。

    注意：不能用「花括号总数 >= 4」当残渣判据——维基正文里出现两对
    正常括号是常事（如「（维基百科，2024年）」「{注释}」类写法），
    这个阈值会把 57/497 条好内容误杀。改为只判「未配对的花括号」。
    """
    if not text:
        return True
    t = text
    if t.count('{') != t.count('}'):
        return True
    if re.search(r"[=｜|]\s*'[^']{0,20}'", t):
        return True
    if re.search(r'[一-鿿]![一-鿿]', t):
        return True
    if len(re.findall(r'\{\s*\{', t)) >= 2:
        return True
    return False


def trim(text: str, limit: int) -> str:
    """截断到指定长度，尽量断在句号。

    断头句（如「名字有三个可能来源，都來自納瓦特爾語：。」）会被读者当成
    残句，所以避开以冒号结尾的截断点。
    """
    if len(text) <= limit:
        return text
    cut = text[:limit]
    best = -1
    for sep in ('。', '；', '，'):
        idx = cut.rfind(sep)
        if idx > limit * 0.6:
            best = max(best, idx)
    if best > 0:
        tail = cut[:best + 1]
        # 截断点前若以冒号收尾，说明后面还有并列内容，改用更早的句号
        if '：' in tail[-12:] or ':' in tail[-12:]:
            for sep in ('。', '；'):
                idx = cut.rfind(sep, 0, best)
                if idx > limit * 0.5:
                    return cut[:idx + 1]
        return tail
    return cut.rstrip('，、,；; ') + '。'


# 库里的 type 字段中英文混用（「帝国」/「state」/「王朝」），统一成中文。
TYPE_ZH = {
    'state': '国家', 'empire': '帝国', 'dynasty': '王朝', 'kingdom': '王国',
    'republic': '共和国', 'principality': '公国', 'city-state': '城邦',
    'city': '城市', 'region': '地区', 'province': '省份', 'state_us': '州',
    'territory': '地区', 'protectorate': '保护国', 'confederation': '邦联',
    'league': '联盟', 'organization': '组织', 'tribal_state': '部落政权',
    'company_state': '特许公司领地', 'parliament': '议会', 'sovereignty': '主权领地',
}


def append_structured(detail: str, t: dict) -> str:
    """给偏短的正文追加一段结构化背景信息。"""
    bits = []
    typ = (t.get('type') or '').strip()
    typ = TYPE_ZH.get(typ.lower(), typ)
    sy, ey = t.get('start_year') or '', t.get('end_year') or ''
    cap = (t.get('capital') or '').strip()

    if typ:
        if sy and ey:
            bits.append(f'本条目属于{typ}，存续时间约为{sy}年至{ey}年。')
        elif sy:
            bits.append(f'本条目属于{typ}，始建于{sy}年。')
        else:
            bits.append(f'本条目属于{typ}。')
    if cap:
        bits.append(f'首都在{cap}。')
    en = (t.get('en_name') or '').strip()
    if en and en != t.get('name'):
        bits.append(f'英文原名：{en}。')
    if not bits:
        return detail
    return detail.rstrip('。') + '。' + ''.join(bits)


def build_from_wikidata(rec, meta, refs):
    """仅有 Wikidata 元数据时的中文简介。"""
    from assemble_fill_payload import build_from_wikidata as _b
    return _b(rec, meta, refs, {})


def merge_meta():
    """合并 sitelink 分片与 claims 分片，返回 {QID: {...}}。"""
    sl = {}
    for p in sorted(glob.glob(WORK + '/wikidata_sl.s*.json')):
        sl.update(load_json(p, {}))
    full = load_json(WORK + '/wikidata_meta.json', {})
    for q, m in full.items():
        cur = sl.setdefault(q, {})
        if q in sl:
            cur.setdefault('claims', m.get('claims') or {})
        else:
            sl[q] = m
    # 补抓的零散 QID（本地缺口清单外的记录）
    for q, m in load_json(WORK + '/ent_extra_meta.json', {}).items():
        cur = sl.setdefault(q, {})
        for k, v in m.items():
            if v and not cur.get(k):
                cur[k] = v
    return sl


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--out', required=True)
    ap.add_argument('--limit', type=int, default=0, help='限制条目数，便于小批量验证')
    args = ap.parse_args()

    # 每个批次一组源文件。本地批用 ent_* 前缀，线上独有批用 oe_* 前缀。
    BATCHES = [
        {
            'targets': WORK + '/ent_thin_targets.json',
            'zh_clean': WORK + '/ent_zh_clean.jsonl',
            'zh_raw': WORK + '/ent_zh_articles.jsonl',
            'zh_map': WORK + '/ent_zh_qid_offset.tsv',
            'en_trans': [WORK + '/ent_en_trans_out.jsonl',
                         WORK + '/ent_noqid_trans_out.jsonl',
                         WORK + '/ent_fix_trans_out.jsonl'],
            'en_raw': [WORK + '/ent_en_articles.jsonl', WORK + '/ent_en_rd_articles.jsonl',
                       WORK + '/ent_noqid_articles.jsonl', WORK + '/ent_noqid_rd_articles.jsonl',
                       WORK + '/ent_fix_articles.jsonl'],
        },
        {
            'targets': WORK + '/online_ent_targets.json',
            'zh_clean': WORK + '/oe_zh_clean.jsonl',
            'zh_raw': WORK + '/oe_zh_articles.jsonl',
            'zh_map': WORK + '/oe_zh_qid_offset.tsv',
            'en_trans': [WORK + '/oe_en_trans_out.jsonl'],
            'en_raw': [WORK + '/oe_en_articles.jsonl', WORK + '/oe_en_rd_articles.jsonl'],
        },
    ]

    meta = merge_meta()
    refs = load_json(WORK + '/wikidata_refs.json', {})

    stat = {}
    out = []
    seen_keys = set()
    for batch in BATCHES:
        # A 档：中文维基正文（标题 -> 清洗后正文）
        zh_clean = {r.get('title'): r for r in load_jsonl(batch['zh_clean'])}
        zh_raw = {r.get('title'): r.get('text', '') for r in load_jsonl(batch['zh_raw'])}
        # A 档：QID -> 中文标题（来自 dump 离线映射）
        zh_title_by_qid = {}
        if os.path.exists(batch['zh_map']):
            for line in open(batch['zh_map'], encoding='utf-8'):
                p = line.rstrip('\n').split('\t')
                if len(p) >= 2:
                    zh_title_by_qid[p[0]] = p[1]

        # B 档：英文维基正文 + 离线翻译（标题 -> 译文）
        en_trans = {}
        for path in batch['en_trans']:
            en_trans.update({r.get('id'): r.get('zh', '') for r in load_jsonl(path)})
        en_raw_by_title = {}
        for path in batch['en_raw']:
            for r in load_jsonl(path):
                en_raw_by_title[r.get('title')] = r.get('text', '')

        # 待富化清单（QID + 名称 + 类型 + 年份）
        targets = load_json(batch['targets'], [])

        for t in targets:
            qid = t.get('qid') or ''
            name = t.get('name') or ''
            # 去重：同一个 QID 在两个批次里都可能出现
            key = ('q', qid) if qid else ('n', name)
            if key in seen_keys:
                continue
            seen_keys.add(key)
            detail = ''
            source = 'none'

            # A. 中文维基条目
            zh_title = zh_title_by_qid.get(qid)
            if zh_title and zh_title in zh_clean:
                raw = zh_raw.get(zh_title, '')
                if not wiki_disambig.is_disambig_zh(raw):
                    cand = clean_zh(zh_clean[zh_title].get('detail', ''))
                    if cand and not is_garbled(cand):
                        detail = cand
                        source = 'zhwiki'

            # B. 英文维基条目 -> 离线翻译
            if not detail and t.get('en_title'):
                en_title = t['en_title']
                if en_title in en_trans:
                    raw_en = en_raw_by_title.get(en_title, '')
                    if not wiki_disambig.is_disambig_en(raw_en):
                        cand = clean_zh(en_trans.get(en_title, ''))
                        if cand and not is_garbled(cand):
                            detail = cand
                            source = 'enwiki+mt'

            # C. 仅 Wikidata 元数据
            if not detail and qid:
                rec = {'external_id': 'wikidata:' + qid, 'title': name, 'name': name}
                wm = build_from_wikidata(rec, meta, refs)
                if wm:
                    cand = clean_zh(wm)
                    if cand and not is_garbled(cand):
                        detail = cand
                        source = 'wikidata'

            stat[source] = stat.get(source, 0) + 1
            if not detail:
                continue
            detail = trim(detail, 1200)
            # 正文偏短时补一段结构化背景（类型、存续年份、首都），
            # 避免详情页只有两三句话。
            if len(detail) < 200:
                detail = append_structured(detail, t)
            summary = t.get('summary') or ''
            if not summary:
                m = re.match(r'(.{25,180}?[。！？；])', detail)
                summary = m.group(1) if m else detail[:120]
            out.append({
                'external_id': 'wikidata:' + qid if qid else None,
                # 无 QID 的条目带 slug，回填命令靠它做名称匹配；
                # 有 QID 的也带 slug 兜底，防止两库 QID 不一致时匹配失败。
                'slug': t.get('slug') or '',
                'name': name,
                'title': name,
                'summary': summary,
                'detail': detail,
                '_source': source,
            })
            if args.limit and len(out) >= args.limit:
                break

    payload = {'events': [], 'people': [], 'entities': out, 'works': []}
    with open(args.out, 'w', encoding='utf-8') as f:
        json.dump(payload, f, ensure_ascii=False, indent=1)
    print('来源分布:', json.dumps(stat, ensure_ascii=False))
    print('产出政权条目:', len(out), '->', args.out)


if __name__ == '__main__':
    main()
