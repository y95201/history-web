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
from wiki_disambig import is_disambig_en, is_disambig_zh  # noqa: E402
WORK = os.environ.get('ENRICH_WORK', '/tmp')

GAP_FILES = [
    ('events', WORK + '/gaps_rich.tsv'),
    ('people', WORK + '/gaps_people_rich.tsv'),
    ('entities', WORK + '/gaps_entities_rich.tsv'),
    ('works', WORK + '/gaps_works_rich.tsv'),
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


def merge_sitelinks():
    """合并所有 Wikidata 分片，返回 {QID: {zh,en,desc_en,desc_zh,sitelinks}}。"""
    import glob
    out = {}
    for p in sorted(glob.glob(WORK + '/wikidata_sl.s*.json')):
        d = load_json(p, {})
        out.update(d)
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
    # 模板剥离后可能残留孤立的 {{ 或 }}
    t = re.sub(r'\{\{|\}\}', '', t)
    # 缺右括号的左括号 + 分隔符（例如「水晶之夜（，或译为」）
    t = re.sub(r'[（(]\s*[，,、；;]\s*', '（', t)
    # 机器翻译/模板剥离后可能残留空括号或只剩标点的括号。
    # 译文里会出现嵌套的「（（））」，单次替换只能吃掉内层，所以要循环到稳定。
    for _ in range(4):
        t2 = re.sub(r'[（(][，,；;、：:\s]*[）)]', '', t)
        if t2 == t:
            break
        t = t2
    # 残留的脚注/缩写标记：(a) (VC) (1)
    t = re.sub(r'[（(][A-Za-z]{1,4}[）)]', '', t)
    t = re.sub(r'[（(]\d{1,2}[）)]', '', t)
    t = re.sub(r'\s+([，。；：、！？])', r'\1', t)
    t = re.sub(r'([，。；：、！？])(?=[\u4e00-\u9fff])', r'\1', t)
    # 数字里的千分位空格："2 203卢比" -> "2203卢比"
    t = re.sub(r'(?<=\d) (?=\d{3}\b)', '', t)
    # 连续标点与括号配平
    t = re.sub(r'([，。；：、！？])\1+', r'\1', t)
    if t.count('（') > t.count('）'):
        t = t.replace('（', '', t.count('（') - t.count('）'))
    if t.count('(') > t.count(')'):
        t = t.replace('(', '', t.count('(') - t.count(')'))
    return t.strip()


def is_garbled(text: str) -> bool:
    """判断正文是否为模板抽取失败产生的垃圾片段。

    典型例子："{一级='wikitable'！国家！澳大利亚} 1963年10月 { {}{{}}{ } } }"
    这种内容会直接显示在页面上，必须拒掉并降级到下一档取源。
    """
    if not text:
        return True
    t = text
    # 只判「未配对的花括号」——正常正文出现两对括号是常事，
    # 用「总数 >= 4」会把好内容误杀（实测误杀 57/497 条政权正文）。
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


def fmt_time(raw: str) -> str:
    """把 Wikidata 的时间字面量格式化成中文。"""
    m = re.match(r'^([+-]?\d{1,6})-(\d{2})-(\d{2})', raw or '')
    if not m:
        return raw or ''
    y, mo, d = int(m.group(1)), int(m.group(2)), int(m.group(3))
    if y < 0:
        return f'公元前{abs(y)}年'
    if mo == 0 or d == 0:
        return f'{y}年'
    return f'{y}年{mo}月{d}日'


def claim_label(item, refs: dict):
    """从一条声明里取出中文标签。"""
    if isinstance(item, dict):
        if item.get('k') == 'time':
            return fmt_time(item.get('v', ''))
        if item.get('zh'):
            return item['zh']
        if item.get('en'):
            return item['en']
        v = item.get('v', '')
        return fmt_time(v) if str(v).startswith('+') or re.match(r'^-?\d{4}-', str(v)) else v
    v = str(item)
    return ref_label(v, refs) if v.startswith('Q') else v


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
            label = claim_label(v, refs)
            if label:
                break
        if not label:
            continue
        if prop == 'P585':
            extra.append(f"发生于{label}")
        elif prop == 'P580':
            extra.append(f"始于{label}")
        elif prop == 'P582':
            extra.append(f"终于{label}")
        else:
            extra.append(f"{PROP_LABEL.get(prop, prop)}{label}")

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
    zh_articles = load_jsonl(WORK + '/zh_articles.jsonl')
    en_clean = load_jsonl(WORK + '/en_zh_clean.jsonl')
    en_trans = load_lines(WORK + '/en_trans_out.jsonl')
    en_raw = load_jsonl(WORK + '/en_articles.jsonl')
    en_raw.update(load_jsonl(WORK + '/en_redirect_articles.jsonl'))
    en_trans.update(load_lines(WORK + '/desc_trans_out.jsonl'))
    # 第二/三批：重译条目 + Wikidata 英文描述的译文
    en_trans.update(load_lines(WORK + '/batch2_out.jsonl'))
    en_trans.update(load_lines(WORK + '/batch3_out.jsonl'))
    meta = load_json(WORK + '/wikidata_meta.json')
    refs = load_json(WORK + '/wikidata_refs.json')
    sl = merge_sitelinks()
    # 合并带 claims 的分片（sitelink 分片不含结构化声明）
    full_meta = load_json(WORK + '/wikidata_meta.json')
    for q, m in full_meta.items():
        if q in sl:
            sl[q].setdefault('claims', m.get('claims') or {})
        else:
            sl[q] = m
    # 合并 API 分片（sitelinks|labels|descriptions）
    import glob
    for p in sorted(glob.glob(WORK + '/wikidata_sl.s*.json')):
        for q, m in load_json(p, {}).items():
            cur = sl.setdefault(q, {})
            for k in ('zh', 'en', 'desc_zh', 'desc_en'):
                if not cur.get(k) and m.get(k):
                    cur[k] = m[k]
            if not cur.get('sitelinks') and m.get('sitelinks'):
                cur['sitelinks'] = m['sitelinks']
    meta = sl

    # QID -> 维基条目标题（sitelink 是唯一可靠映射；库内译名与维基规范名系统性不同）
    en_qid, zh_qid = {}, {}

    # 优先用 dump 离线链路（QID -> 标题），比 API 更全
    def load_qid_titles(path, col=1):
        m = {}
        if not os.path.exists(path):
            return m
        for line in open(path, encoding='utf-8'):
            p = line.rstrip('\n').split('\t')
            if len(p) > col and p[col]:
                m[p[0]] = p[col]
        return m

    zh_qid.update(load_qid_titles(WORK + '/zh_qid_offset.tsv', 1))
    en_qid.update(load_qid_titles(WORK + '/en_qid_offset.tsv', 1))

    # 再用 Wikidata API 的 sitelink 补充
    for q, m in sl.items():
        s = m.get('sitelinks') or {}
        if s.get('enwiki'):
            en_qid.setdefault(q, s['enwiki'])
        if s.get('zhwiki'):
            zh_qid.setdefault(q, s['zhwiki'])
    # 兜底：老格式的 QID->英文标题表
    try:
        for line in open(WORK + '/gap_qid_en.tsv', encoding='utf-8'):
            q, t = line.rstrip('\n').split('\t')
            en_qid.setdefault(q, t)
    except FileNotFoundError:
        pass

    # enwiki 重定向：库内 title_en -> 正名（正文按正名抓取）
    redir = {}
    try:
        for line in open(WORK + '/en_redirect_map.tsv', encoding='utf-8'):
            p = line.rstrip('\n').split('\t')
            if len(p) >= 2:
                redir[p[0]] = p[1]
    except FileNotFoundError:
        pass

    def find_clean(title):
        """在清洗结果里找正文，必要时跟随重定向。"""
        if not title:
            return None
        if title in en_clean:
            return en_clean[title]
        t = redir.get(title)
        if t and t in en_clean:
            return en_clean[t]
        return None

    def resolve_title(title):
        """把标题解析成实际抓到的那个条目标题（跟随重定向）。"""
        if not title:
            return title
        if title in en_raw:
            return title
        t = redir.get(title)
        return t if t and t in en_raw else title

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
    fb = {k: {str(r['id']): r for r in load_json(f'{WORK}/fallback_{k}.json', [])}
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
                cand = clean_zh(d_zh or s_zh)
                if cand and not is_disambig_zh(raw) and not is_garbled(cand):
                    detail = cand
                    source = 'zhwiki'
            # B. 英文维基条目 -> 机器翻译
            if not detail and src and src[0] == 'en':
                c = find_clean(src[1])
                real_title = resolve_title(src[1])
                raw_en = en_raw.get(real_title, {}).get('text', '')
                if c and not is_disambig_en(raw_en):
                    cand = clean_zh(en_trans.get(c.get('detail', '')) or '')
                    if cand and not is_garbled(cand):
                        detail = cand
                        source = 'enwiki+mt'
            # C. 仅 Wikidata 元数据
            if not detail:
                wm = build_from_wikidata(r, meta, refs, en_trans)
                if wm:
                    detail = clean_zh(wm)
                    source = 'wikidata'
            # D. 结构化兜底
            if not detail:
                f = fb.get(kind, {}).get(str(r['id']))
                if f:
                    detail = clean_zh(f.get('detail', ''))
                    source = 'fallback-structured'

            src_stat[source] = src_stat.get(source, 0) + 1
            if not detail:
                continue

            detail = trim(detail, 2000 if kind != 'events' else 2200)
            summary = make_summary(detail) or trim(detail, 160)
            entry = {'id': r['id'], 'summary': summary, 'detail': detail,
                     '_source': source}
            # 跨库匹配键：external_id(QID) 优先，著作用标题
            ext = (r.get('external_id') or '').strip()
            if ext and ext.lower() != 'null':
                entry['external_id'] = ext
            if kind == 'works':
                if r.get('title'):
                    entry['title'] = r['title']
                if r.get('title_en'):
                    entry['title_en'] = r['title_en']
                if r.get('created_year'):
                    entry['created_year'] = r['created_year']
            payload[kind].append(entry)

    out = WORK + '/fill_payload.json'
    json.dump(payload, open(out, 'w', encoding='utf-8'), ensure_ascii=False)
    for k, v in payload.items():
        print(f'{k}: {len(v)}')
    print('来源分布:', src_stat)
    print('->', out)


if __name__ == '__main__':
    main()
