#!/usr/bin/env python3
"""英文维基 wikitext -> 可读英文正文，切分为 summary / detail。

与中文版 wikitext_to_text.py 的差异：
  1. 模板用括号配平扫描器剥离（正则无法处理嵌套 {{a|{{b}}}} ）
  2. 保留空格（中文版为无空格语言设计，summarize 会把 \s 全删）
  3. 章节过滤增加英文模板名（Infobox / Short description 等）

用法: python3 en_wikitext_to_text.py <raw.jsonl> <out.jsonl>
"""
import html
import json
import re
import sys

RE_REF = re.compile(r'<ref[^>]*?/>|<ref[^>]*?>.*?</ref>', re.S | re.I)
RE_COMMENT = re.compile(r'<!--.*?-->', re.S)
RE_HTML_TAG = re.compile(r'<[^>]+>')
RE_MATH = re.compile(r'<math[^>]*>.*?</math>', re.S | re.I)
RE_TOC = re.compile(r'\{\{\s*(?:TOC|TOCright)\b[^}]*\}\}', re.I)
RE_WS = re.compile(r'[ \t]+')
RE_NL = re.compile(r'\n{3,}')
RE_HEADING = re.compile(r'^\s*(={2,4})\s*(.+?)\s*\1\s*$', re.M)
RE_BOLD = re.compile(r"'{2,5}")
RE_EXTLINK_TEXT = re.compile(r'\[https?://\S+\s+([^\]]*)\]')
RE_EXTLINK = re.compile(r'\[https?://\S+\]')
RE_FILE_PREFIX = re.compile(r'^\s*(?:File|Image)\s*:', re.I)
RE_CAT_PREFIX = re.compile(r'^\s*(?:Category)\s*:', re.I)
# 名称注释：如 "(Afrikaans: ..., lit. '...')" "( ; Greek: ...)"，翻译后会变成噪声
RE_PAREN_COLON = re.compile(r'\([^()]{0,300}:[^()]{0,300}\)')
RE_PAREN_SEMI = re.compile(r'\(\s*;[^()]{0,300}\)')
# 母语名注释：含中日韩字符的括注（如 "Confucius (孔丘, 孔丘, 孔夫子; 551–479 BCE)"），
# 清洗后只剩空括号，译文里会变成「（，）」这种噪声，整段去掉。
RE_PAREN_CJK = re.compile(r'\([^()]{0,300}[\u3040-\u30ff\u3400-\u9fff][^()]{0,300}\)')
# 只含分隔符的空括号：模板被剥除后留下，如 {{lang|it|Guerra Bianca}} -> "()"
# 这类噪声会让翻译模型输出崩坏（实测 White War 条目译文变成一串逗号）。
RE_PAREN_EMPTY = re.compile(r'\(\s*[,;、:：\s]*\)')

SKIP_SECTION = re.compile(
    r'^(See also|References?|Notes?|Further reading|External links|Bibliography|'
    r'Citations?|Footnotes?|Sources?|Works|Specific works|Gallery|Works cited|'
    r'Further works|Primary sources|Secondary sources|Timeline|Notes and references|'
    r'Footnotes and references|External links and references|'
    r'参见|參見|参考|參考|注释|註釋|注解|外部链接|外部連結|延伸阅读|延伸閱讀|'
    r'相关条目|相關條目|参考文献|參考文獻|脚注|腳註|来源|來源)\s*$', re.I)

# 这些模板的参数就是要丢弃的元信息
DROP_TEMPLATE = re.compile(
    r'^\s*(?:Short description|Redirect\d?|Featured article|Good article|'
    r'Featured list|Pp-move|Pp-redirect|Protection padlock|Use dmy dates|'
    r'Use Oxford spelling|Use American English|About|Authority control|'
    r'Infobox|See also|TOC limit|Main|Further|Refn|Sfn|R\s*|R\||'
    r'Citation needed|Cite web|Cite book|Cite journal|'
    r'Birth date and age|Death date and age|Death date and age|'
    r'Eastern date|tooltip|nowrap|lang|interlang|sort|Unsourced)\b', re.I)


def strip_templates(text: str) -> str:
    """剥离所有 {{...}} 模板（括号配平扫描，支持嵌套）。

    只保留正文散文：信息框、音频、IPA、引用等模板全部丢弃，
    避免模板参数污染正文。
    """
    out = []
    i = 0
    n = len(text)
    while i < n:
        if text.startswith('{{', i):
            depth = 0
            j = i
            while j < n:
                if text.startswith('{{', j):
                    depth += 1
                    j += 2
                    continue
                if text.startswith('}}', j):
                    depth -= 1
                    j += 2
                    if depth == 0:
                        break
                    continue
                j += 1
            if depth != 0:            # 未配平，剩余当普通文本
                out.append(text[i:])
                break
            i = j
            continue
        out.append(text[i])
        i += 1
    return ''.join(out)


def remove_links_with_prefix(text, prefix_re):
    out = []
    i = 0
    n = len(text)
    while i < n:
        if text.startswith('[[', i):
            depth = 1
            j = i + 2
            while j < n and depth:
                if text.startswith('[[', j):
                    depth += 1
                    j += 2
                elif text.startswith(']]', j):
                    depth -= 1
                    j += 2
                else:
                    j += 1
            inner = text[i + 2:j - 2] if depth == 0 else text[i + 2:]
            if prefix_re.match(inner):
                i = j
                continue
            out.append(text[i:j])
            i = j
        else:
            out.append(text[i])
            i += 1
    return ''.join(out)


def clean(text: str) -> str:
    if not text:
        return ''
    t = html.unescape(text)
    t = RE_COMMENT.sub('', t)
    t = RE_MATH.sub('', t)
    t = RE_TOC.sub('', t)
    t = remove_links_with_prefix(t, RE_FILE_PREFIX)
    t = remove_links_with_prefix(t, RE_CAT_PREFIX)
    t = RE_REF.sub('', t)
    t = strip_templates(t)
    t = RE_HTML_TAG.sub('', t)
    # 内部链接 [[目标|显示]] -> 显示
    t = re.sub(r'\[\[[^\]|]*\|([^\]]*)\]\]', r'\1', t)
    t = re.sub(r'\[\[([^\]]*)\]\]', r'\1', t)
    t = RE_BOLD.sub('', t)
    t = RE_EXTLINK_TEXT.sub(r'\1', t)
    t = RE_EXTLINK.sub('', t)
    t = RE_PAREN_COLON.sub(' ', t)
    t = RE_PAREN_SEMI.sub(' ', t)
    t = RE_PAREN_CJK.sub(' ', t)
    # 循环清理嵌套空括号：("(, )") 这类剥模板残留
    for _ in range(4):
        t2 = RE_PAREN_EMPTY.sub(' ', t)
        if t2 == t:
            break
        t = t2
    t = html.unescape(t)
    t = RE_WS.sub(' ', t)
    t = re.sub(r' *\n *', '\n', t)
    t = RE_NL.sub('\n\n', t)
    lines = [ln.strip() for ln in t.split('\n')]
    return '\n'.join(ln for ln in lines if ln)


def split_sections(wikitext: str):
    body = re.sub(r'^<text[^>]*>\s*', '', wikitext)
    body = re.sub(r'\s*</text>\s*$', '', body)
    body = html.unescape(body)
    parts = RE_HEADING.split(body)
    sections = []
    if parts and parts[0].strip():
        sections.append(('', parts[0]))
    i = 1
    while i + 2 < len(parts) + 1 and i + 1 < len(parts):
        sections.append((parts[i + 1].strip(), parts[i + 2] if i + 2 < len(parts) else ''))
        i += 3
    return sections


def build(wikitext: str):
    sections = split_sections(wikitext)
    lead = ''
    out = []
    for title, content in sections:
        if SKIP_SECTION.match(title or ''):
            continue
        txt = clean(content)
        if not txt:
            continue
        if not title and not lead:
            lead = txt
        out.append((title, txt))
    return lead, out


def summarize(lead: str, sections):
    flat = re.sub(r'[ \t]+', ' ', lead).strip()
    # 取第一句做摘要（英文以 . 结尾）
    m = re.match(r'(.{30,300}?[.!?])(\s|$)', flat)
    summary = (m.group(1) if m else flat[:280]).strip()

    parts = [flat] if flat else []
    for title, txt in sections:
        if title == '':
            continue
        t = re.sub(r'[ \t]+', ' ', txt).strip()
        if len(t) < 30:
            continue
        parts.append(f'{title}: {t}')
    detail = '\n\n'.join(parts).strip()
    # 英文 1200 字符 ≈ 中文 400-600 字，与库内既有 detail 规范一致
    if len(detail) > 1200:
        cut = detail[:1200]
        dot = max(cut.rfind('. '), cut.rfind('\n'))
        detail = (cut[:dot + 1] if dot > 700 else cut).rstrip(' ,;:-') + '.'
    return summary, detail


def main():
    src, dst = sys.argv[1], sys.argv[2]
    n = short = 0
    with open(src, encoding='utf-8') as fi, open(dst, 'a', encoding='utf-8') as fo:
        for line in fi:
            line = line.strip()
            if not line:
                continue
            try:
                rec = json.loads(line)
            except Exception:
                continue
            lead, sections = build(rec.get('text', ''))
            summary, detail = summarize(lead, sections)
            if len(detail) < 80:
                short += 1
                continue
            fo.write(json.dumps({
                'title': rec.get('title', ''),
                'summary': summary,
                'detail': detail,
            }, ensure_ascii=False) + '\n')
            n += 1
            if n % 500 == 0:
                fo.flush()
                print(f'  converted {n} (skipped short {short})', flush=True)
    print(f'done converted={n} short_skipped={short}', flush=True)


if __name__ == '__main__':
    main()
