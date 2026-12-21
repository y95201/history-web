#!/usr/bin/env python3
"""组装历史库详情回填数据。

四类记录各自按以下优先级取源：
  A. 中文维基条目  -> 直接用中文原文（质量最高，仅 ~80 条）
  B. 英文维基条目  -> 清洗后离线翻译成中文（~4300 条）
  C. 仅 Wikidata  -> 用中文标签 + 英文描述(翻译) + 结构化声明拼装（~4000 条）
  D. 都没有        -> 用库内结构化字段生成兜底说明

输入:
  /tmp/zh_articles.jsonl     中文维基正文 {title, text}
  /tmp/en_articles.jsonl     英文维基正文 {title, text}
  /tmp/en_zh_clean.jsonl     英文清洗结果 {title, summary, detail}
  /tmp/en_zh_trans.jsonl     英文译文 {id, zh}
  /tmp/wikidata_meta.json    Wikidata 元数据 {QID: {...}}
  /tmp/wikidata_refs.json    被引用实体的标签 {QID: {zh,en}}
  /tmp/gaps_rich.tsv 等      库内结构化字段

输出:
  /tmp/fill_payload.json     可直接喂给 history:zhwiki-fill
"""
import json
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import en_wikitext_to_text as E  # noqa: E402

GAP_FILES = [
    ('events', '/tmp/gaps_rich.tsv'),
    ('people', '/tmp/gaps_people_rich.tsv'),
    ('entities', '/tmp/gaps_entities_rich.tsv'),
    ('works', '/tmp/gaps_works_rich.tsv'),
]

# Wikidata 结构化声明 -> 中文连接词
CLAIM_TEXT = {
    'P585': '事件发生时间',
    'P580': '起始时间',
    'P582': '结束时间',
    'P17': '所属国家',
    'P131': '所在地区',
    'P276': '发生地点',
    'P30': '所属大洲',
    'P19': '出生地',
    'P20': '逝世地',
    'P36': '首都',
    'P106': '职业',
    'P27': '国籍',
    'P463': '所属组织',
}

PROP_LABEL = {
    'P585': '发生于', 'P580': '始于', 'P582': '终于', 'P17': '所属国家为',
    'P131': '所在地区为', 'P276': '发生地点为', 'P30': '所属大洲为',
    'P19': '出生地为', 'P20': '逝世地为', 'P36': '首都是', 'P106': '职业为',
    'P27': '国籍为', 'P463': '隶属于',
}


def load_json(path, default=None):
    if not os.path.exists(path):
        return default if default is not None else {}
    try:
        return json.load(open(path, encoding='utf-8'))
    except Exception:
        return default if default is not None else {}


def load_jsonl(path):
    out = {}
    if not os.path.exists(path):
        return out
    for line in open(path, encoding='utf-8'):
        line = line.strip()
        if not line:
            continue
        try:
            r = json.loads(line)
        except Exception:
            continue
        if 'title' in r:
            out[r['title']] = r
    return out


def load_lines(path):
    out = {}
    if not os.path.exists(path):
        return out
    for line in open(path, encoding='utf-8'):
        line = line.strip()
        if not line:
            continue
        try:
            r = json.loads(line)
        except Exception:
            continue
        if 'id' in r:
            out[r['id']] = r.get('zh', '')
    return out


def clean_zh(t: str) -> str:
    """中文正文：转简体并去掉残留模板标记。"""
    if not t:
        return ''
    try:
        import opencc
        t = opencc.OpenCC('t2s').convert(t)
    except Exception:
        pass
    t = re.sub(r'[ \t]+', ' ', t)
    t = re.sub(r'\n{3,}', '\n\n', t)
    return t.strip()


def trim(text: str, limit: int) -> str:
    text = (text or '').strip()
    if len(text) <= limit:
        return text
    cut = text[:limit]
    for sep in ('。', '！', '？', '\n'):
        i = cut.rfind(sep)
        if i > limit * 0.6:
            return cut[:i + 1]
    return cut.rstrip('，,、;；:： ') + '。'


def make_summary(detail: str) -> str:
    detail = (detail or '').strip()
    if not detail:
        return ''
    m = re.match(r'(.{20,180}?[。！？])', detail.replace('\n', ''))
    return m.group(1) if m else detail[:180]


def ref_label(qid: str, refs: dict):
    r = refs.get(qid)
    if not r:
        return None
    return r.get('zh') or r.get('en')


def build_from_wikidata(rec: dict, meta: dict, refs: dict, trans: dict):
    """仅有 Wikidata 元数据时的中文简介。没有实质信息时返回空串。"""
    qid = (rec.get('external_id') or '').split(':')[-1]
    if not qid:
        return ''
    m = meta.get(qid)
    if not m:
        return ''
    name = rec.get('title') or rec.get('name') or m.get('zh') or m.get('en') or ''
    if not name:
        return ''
    desc_zh = m.get('desc_zh') or ''
    desc_en = m.get('desc_en') or ''

    if desc_zh:
        desc = desc_zh
    elif desc_en:
        desc = trans.get(desc_en) or desc_en
    else:
        desc = ''

    claims = m.get('claims') or {}
    extra = []
    for prop in ('P585', 'P580', 'P582', 'P17', 'P131', 'P276', 'P30', 'P19', 'P20',
                 'P36', 'P106', 'P27'):
        vals = claims.get(prop)
        if not vals:
            continue
        label = None
        for v in vals:
            label = ref_label(v, refs) if str(v).startswith('Q') else v
            if label:
                break
        if not label:
            continue
        if prop == 'P585':
            extra.append(f"时间为{label}")
        elif prop == 'P580':
            extra.append(f"始于{label}")
        elif prop == 'P582':
            extra.append(f"终于{label}")
        else:
            extra.append(f"{PROP_LABEL.get(prop, prop)} {label}")

    if not desc and not extra:
        return ''

    sentences = []
    if desc:
        sentences.append(f"「{name}」是{desc.rstrip('。')}。")
    else:
        sentences.append(f"「{name}」是本库收录的一个历史条目。")
    if extra:
        sentences.append('；'.join(extra) + '。')
    sentences.append(f"本条目依据 Wikidata 条目 {qid} 建立，当前尚未经过史学人工核验。")
    return ''.join(sentences)


def main():
    zh_articles = load_jsonl('/tmp/zh_articles.jsonl')
    en_clean = load_jsonl('/tmp/en_zh_clean.jsonl')
    en_trans = load_lines('/tmp/en_trans_out.jsonl')
    en_trans.update(load_lines('/tmp/desc_trans_out.jsonl'))
    meta = load_json('/tmp/wikidata_meta.json')
    refs = load_json('/tmp/wikidata_refs.json')
    en_qid = {}
    try:
        for line in open('/tmp/gap_qid_en.tsv', encoding='utf-8'):
            q, t = line.rstrip('\n').split('\t')
            en_qid[q] = t
    except FileNotFoundError:
        pass
    zh_qid = load_json('/tmp/qid2zh.json')

    # 记录 -> 维基条目标题
    rec_title = {}
    for kind, path in GAP_FILES:
        if not os.path.exists(path):
            continue
        for line in open(path, encoding='utf-8'):
            line = line.strip()
            if not line:
                continue
            r = json.loads(line)
            qid = (r.get('external_id') or '').split(':')[-1]
            rid = f"{kind}:{r['id']}"
            t_zh = zh_qid.get(qid)
            t_en = en_qid.get(qid)
            if t_zh:
                rec_title[rid] = ('zh', t_zh)
            elif t_en:
                rec_title[rid] = ('en', t_en)
            elif r.get('title_en'):
                rec_title[rid] = ('en', r['title_en'])
            elif r.get('name_en'):
                rec_title[rid] = ('en', r['name_en'])

    payload = {'events': [], 'people': [], 'entities': [], 'works': []}
    src_stat = {}
    fb = {k: {str(r['id']): r for r in load_json(f'/tmp/fallback_{k}.json', [])}
          for k in ('events', 'people', 'entities', 'works')}

    for kind, path in GAP_FILES:
        if not os.path.exists(path):
            continue
        for line in open(path, encoding='utf-8'):
            line = line.strip()
            if not line:
                continue
            r = json.loads(line)
            rid = f"{kind}:{r['id']}"
            src = rec_title.get(rid)
            detail = ''
            source = 'none'

            # A. 中文维基条目
            if src and src[0] == 'zh' and src[1] in zh_articles:
                raw = zh_articles[src[1]].get('text', '')
                lead, secs = E.build(raw)
                s_zh, d_zh = E.summarize(lead, secs)
                detail = clean_zh(d_zh or s_zh)
                source = 'zhwiki'
            # B. 英文维基条目 -> 机器翻译
            if not detail and src and src[0] == 'en' and src[1] in en_clean:
                c = en_clean[src[1]]
                detail = clean_zh(en_trans.get(c.get('detail', '')) or '')
                if detail:
                    source = 'enwiki+mt'
            # C. 仅 Wikidata 元数据
            if not detail:
                wm = build_from_wikidata(r, meta, refs, en_trans)
                if wm:
                    detail = wm
                    source = 'wikidata'
            # D. 结构化兜底
            if not detail:
                f = fb.get(kind, {}).get(str(r['id']))
                if f:
                    detail = f.get('detail', '')
                    source = 'fallback-structured'

            src_stat[source] = src_stat.get(source, 0) + 1
            if not detail:
                continue

            detail = trim(detail, 2000 if kind != 'events' else 2200)
            summary = make_summary(detail) or trim(detail, 160)
            payload[kind].append({'id': r['id'], 'summary': summary, 'detail': detail,
                                  '_source': source})

    out = '/tmp/fill_payload.json'
    json.dump(payload, open(out, 'w', encoding='utf-8'), ensure_ascii=False)
    for k, v in payload.items():
        print(f'{k}: {len(v)}')
    print('来源分布:', src_stat)
    print('->', out)


if __name__ == '__main__':
    main()
