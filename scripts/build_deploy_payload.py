#!/usr/bin/env python3
"""构建部署用的回填载荷（跨库通用）。

线上库与本地库是不同快照：
  * 线上缺的内容，本地可能已补好（首轮回填、结构化字段）
  * 线上有、本地没有的记录（只存在于线上）
所以部署载荷 = 本地全量正文 + 本轮新增内容 + 线上独有记录的补写内容。

匹配键（由 history:zhwiki-fill 依次尝试）：
  events/people/entities  external_id(QID) -> 名称 -> id
  works                   标题(+创作年份) -> 英文原名 -> id

用法:
  python3 scripts/build_deploy_payload.py
输出: $ENRICH_WORK/deploy_payload.json 与 database/data/zhwiki/fill-deploy.json
"""
import json
import os
import re

WORK = os.environ.get('ENRICH_WORK', '/tmp')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT_LOCAL = os.path.join(ROOT, 'database', 'data', 'zhwiki', 'fill-deploy.json')

WORK_TYPE_ZH = {
    'book': '著作', 'manuscript': '手稿', 'article': '文章', 'journal': '期刊',
    'newspaper': '报纸', 'poem': '诗集', 'play': '戏剧', 'report': '报告',
    'letter': '书信', 'map': '地图', 'treaty': '条约', 'law': '法令',
}


def clean_zh(t):
    if not t:
        return ''
    try:
        import opencc
        t = opencc.OpenCC('t2s').convert(t)
    except Exception:
        pass
    t = re.sub(r'[ \t]+', ' ', t)
    t = re.sub(r'[（(][，,；;、：:\s]*[）)]', '', t)
    t = re.sub(r'[（(][A-Za-z]{1,4}[）)]', '', t)
    t = re.sub(r'\s+([，。；：、！？])', r'\1', t)
    t = re.sub(r'(?<=\d) (?=\d{3}\b)', '', t)
    return t.strip()


def make_summary(detail):
    detail = (detail or '').strip()
    m = re.match(r'(.{20,180}?[。！？])', detail.replace('\n', ''))
    return m.group(1) if m else detail[:180]


def norm(s):
    return re.sub(r'[\s《》"\'’]', '', (s or '')).strip()


def build_work_fallback(row):
    """线上独有著作：用它自己的结构化字段生成诚实的兜底说明。"""
    title = (row.get('title') or '').strip()
    en = (row.get('title_en') or '').strip()
    year = row.get('created_year')
    tz = WORK_TYPE_ZH.get((row.get('work_type') or '').lower(), '文献')
    if title.startswith('《') and title.endswith('》'):
        title = title[1:-1]
    lead = f"《{title}》是一部创作于{year}年的{tz}。" if year else f"《{title}》是一部{tz}。"
    parts = [lead]
    if en and en != title:
        parts.append(f"英文原名：{en}。")
    if row.get('creator_display'):
        parts.append(f"作者或编者：{row['creator_display']}。")
    if row.get('origin_location'):
        parts.append(f"成书或出版地：{row['origin_location']}。")
    parts.append("本条目目前仅有结构化元数据，尚未经过史学人工核验，作品内容简介有待补充。")
    return ''.join(parts)


def main():
    local = json.load(open(os.path.join(WORK, 'local_content.json'), encoding='utf-8'))
    new = json.load(open(os.path.join(WORK, 'fill_payload.json'), encoding='utf-8'))

    # 本轮新增译文（线上独有事件）
    extra = {}
    p = os.path.join(WORK, 'extra_clean.jsonl')
    if os.path.exists(p):
        trans = {}
        p2 = os.path.join(WORK, 'extra_trans_out.jsonl')
        if os.path.exists(p2):
            for line in open(p2, encoding='utf-8'):
                try:
                    r = json.loads(line)
                except Exception:
                    continue
                trans[r['id']] = r.get('zh', '')
        for line in open(p, encoding='utf-8'):
            r = json.loads(line)
            d = trans.get(r.get('detail')) or trans.get(r.get('summary')) or ''
            if d:
                extra[r['title']] = clean_zh(d)

    payload = {'events': [], 'people': [], 'entities': [], 'works': []}
    seen = {k: set() for k in payload}

    def push(kind, entry):
        # 去重键优先级：external_id(QID) > id > 标题。
        # 注意不能只看 id——本地库与线上库的 id 分配完全不同，
        # 同一 id 在两边可能是两条不同的记录，必须让 QID 参与去重。
        eid = entry.get('external_id')
        if eid:
            key = ('e', kind, eid)
        elif entry.get('id') is not None:
            key = ('i', kind, entry['id'])
        else:
            key = ('t', kind, norm(entry.get('title') or entry.get('name')),
                   norm(entry.get('title_en')))
        if key in seen[kind]:
            return
        seen[kind].add(key)
        payload[kind].append(entry)

    # 0) 线上独有 QID 的事件（按线上自己的 QID 精确匹配，内容单独抓取）
    oo_path = os.path.join(WORK, 'online_only_events.json')
    if os.path.exists(oo_path):
        oo = json.load(open(oo_path, encoding='utf-8'))
        for r in oo.get('events', []):
            push('events', {
                'id': r.get('id'),
                'external_id': r.get('external_id'),
                'title': r.get('title'),
                'title_en': r.get('title_en'),
                'summary': r.get('summary'),
                'detail': r.get('detail'),
            })
        print(f'线上独有 QID 事件: {len(oo.get("events", []))} 条')

    # 1) 本轮新增内容（优先级最高）
    # 本地全量内容按 id 建索引，用来给新增条目补齐匹配键（name/title 等）
    local_by_id = {}
    for kind in payload:
        for r in local.get(kind, []):
            local_by_id[(kind, r.get('id'))] = r

    for kind in payload:
        for r in new.get(kind, []):
            e = {'id': r['id'], 'summary': r['summary'], 'detail': r['detail']}
            src = local_by_id.get((kind, r['id']), {})
            for k in ('external_id', 'title', 'title_en', 'created_year', 'name'):
                val = r.get(k) or src.get(k)
                if val:
                    e[k] = val
            push(kind, e)

    # 2) 本地库已有正文（本地已补好的，线上同样需要）
    for kind in payload:
        for r in local.get(kind, []):
            body = r.get('detail') or r.get('biography') or r.get('description')
            if not body:
                continue
            e = {'id': r['id'], 'summary': make_summary(body) or body[:180],
                 'detail': clean_zh(body)}
            for k in ('external_id', 'title', 'title_en', 'created_year'):
                if r.get(k):
                    e[k] = r[k]
            if kind in ('people', 'entities') and r.get('name'):
                e['name'] = r['name']
            push(kind, e)

    # 3) 线上独有记录
    online_path = os.path.join(WORK, 'online_only.json')
    if os.path.exists(online_path):
        on = json.load(open(online_path, encoding='utf-8'))
        for kind in payload:
            for r in on.get(kind, []):
                if kind == 'works':
                    body = build_work_fallback(r)
                else:
                    body = (extra.get(r.get('_en_title', ''))
                            or extra.get(r.get('title_en', ''))
                            or r.get('detail') or '')
                if not body:
                    continue
                e = {'summary': make_summary(body) or body[:180], 'detail': clean_zh(body)}
                for k in ('external_id', 'title', 'title_en', 'created_year', 'name'):
                    if r.get(k):
                        e[k] = r[k]
                push(kind, e)

    for k, v in payload.items():
        print(f'{k}: {len(v)}')
    out = os.path.join(WORK, 'deploy_payload.json')
    json.dump(payload, open(out, 'w', encoding='utf-8'), ensure_ascii=False)
    json.dump(payload, open(OUT_LOCAL, 'w', encoding='utf-8'),
              ensure_ascii=False, indent=1)
    size = os.path.getsize(OUT_LOCAL) / 1048576
    print(f'-> {out}')
    print(f'-> {OUT_LOCAL} ({size:.1f} MB)')


if __name__ == '__main__':
    main()
