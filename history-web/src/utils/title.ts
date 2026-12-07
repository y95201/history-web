/** 判断文本是否包含中文字符 */
export function hasChinese(text?: string | null): boolean {
  if (!text) return false
  return /[\u4e00-\u9fff]/.test(text)
}

/**
 * 标题是否属于「尚无中文译名」。
 * 数据集里有相当一批条目在 Wikidata 上没有中文标签，
 * 早期以英文原名入库；这里用于在界面上给出提示。
 */
export function isUntranslated(title?: string | null): boolean {
  if (!title) return false
  const trimmed = title.trim()
  if (!trimmed) return false
  return !hasChinese(trimmed)
}
