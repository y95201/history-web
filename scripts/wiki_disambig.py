#!/usr/bin/env python3
"""识别维基百科的「消歧义页」（disambiguation page）。

消歧义页正文形如「××可能指：××（1234年）…××（5678年）」，是条目清单而不是
史实叙述。直接拿去当详情页会让读者看到一串名字/年份列表，属于误导性内容，
必须识别出来并让取源逻辑降级到别的档位。

判定在**源文本层**做（而不是译文层），因为英文原文的 "may refer to" 与
{{disambiguation}} 模板是明确的机器可读信号；译文里的「可以指」既可能来自
消歧义页，也可能是正常句子的一部分（例如「三宝可以指代他」），无法可靠区分。

用法:
  from wiki_disambig import is_disambig_en, is_disambig_zh
"""
import re

# 消歧义模板（英文维基）
RE_EN_TPL = re.compile(
    r'\{\{\s*(?:disambiguation|dab|hndis|geodis|disambig|set\s*index|surname|given\s*name)\b',
    re.I)

# 导言里的典型措辞（英文维基）
RE_EN_LEAD = re.compile(
    r'\bmay\s+(?:also\s+)?refer\s+to\b'
    r'|\brefers\s+to\s+(?:the\s+following|one\s+of|any\s+of)\b'
    r'|\bcan\s+(?:also\s+)?refer\s+to\b'
    r'|\bis\s+a\s+disambiguation\b',
    re.I)

# 消歧义模板（中文维基）
RE_ZH_TPL = re.compile(r'\{\{\s*(?:消歧义|消歧義|disambig)')

# 导言里的典型措辞（中文维基）
RE_ZH_LEAD = re.compile(r'(?:可能指|可以指|通常指|可指以下|指以下)')


def _lead(raw: str, limit: int) -> str:
    """取导言部分（第一个二级标题之前）的前若干字符。"""
    if not raw:
        return ''
    head = raw.split('\n==')[0]
    return head[:limit]


def is_disambig_en(raw: str) -> bool:
    """英文维基原始 wikitext 是否为消歧义页。"""
    if not raw:
        return False
    if RE_EN_TPL.search(raw):
        return True
    return bool(RE_EN_LEAD.search(_lead(raw, 1200)))


def is_disambig_zh(raw: str) -> bool:
    """中文维基原始 wikitext 是否为消歧义页。"""
    if not raw:
        return False
    if RE_ZH_TPL.search(raw):
        return True
    return bool(RE_ZH_LEAD.search(_lead(raw, 600)))
