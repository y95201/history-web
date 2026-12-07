import request from './request'
import type { AxiosResponse } from 'axios'

/**
 * 历史数据相关 API
 * 对应后端 /api 路由
 */

// ============ 类型定义 ============

export interface HistoricalPeriod {
  id: number
  name: string
  start_year: number
  end_year: number
  description?: string
}

export interface HistoricalEvent {
  id: number
  external_id?: string
  title: string
  title_en?: string
  start_year: number
  end_year?: number
  /** 时间精度: exact=精确年份, approximate=大致年代 */
  year_precision?: string
  location?: string
  location_name?: string
  latitude?: number    // API 返回可能是 string，会在 normalizeEvent 中转换
  longitude?: number
  summary?: string
  detail?: string
  region?: string
  civilization?: string
  source?: string
  /** 重要性: 1-5, 1=普通, 5=重大 */
  importance?: number
  period?: HistoricalPeriod
  period_id?: number
  political_entity_id?: number
  year_display?: string
}

export interface HistoricalPerson {
  id: number
  name: string
  birth_year?: number
  death_year?: number
  birth_place?: string
  summary?: string
  events?: HistoricalEvent[]
}

export interface Region {
  id: number
  name: string
  description?: string
  civilization?: string
}

// ============ 原始 API 类型（后端返回，可能 latitude/longitude 是字符串） ============
interface RawHistoricalEvent extends Omit<HistoricalEvent, 'latitude' | 'longitude'> {
  latitude?: string | number | null
  longitude?: string | number | null
}

/**
 * 后端 → 前端 数据归一化
 *
 * 核心职责：
 *   - 把后端返回的字符串经纬度转为 number（后端 migration 是 decimal，json 序列化成 string）
 *   - 兼容 location_name / location 字段
 *   - 统一 year_display 生成（处理公元前 + 公元 + 无公元 0 年）
 *
 * 所有后端返回的事件都必须经过此函数再传入 Store。
 */
export function normalizeEvent(raw: RawHistoricalEvent): HistoricalEvent {
  const lat = typeof raw.latitude === 'string'
    ? parseFloat(raw.latitude)
    : raw.latitude ?? undefined
  const lng = typeof raw.longitude === 'string'
    ? parseFloat(raw.longitude)
    : raw.longitude ?? undefined

  // 跳过无法解析的"null 字符串"
  if (typeof lat === 'number' && isNaN(lat)) return { ...raw, latitude: undefined, longitude: undefined }
  if (typeof lng === 'number' && isNaN(lng)) return { ...raw, latitude: undefined, longitude: undefined }

  const e: HistoricalEvent = {
    ...raw,
    latitude: lat as number | undefined,
    longitude: lng as number | undefined,
    location: raw.location || raw.location_name,
  }

  // 自动生成 year_display（如果后端没返回）
  if (!e.year_display) {
    e.year_display = formatYear(e.start_year, e.end_year)
  }

  return e
}

/**
 * 格式化年份显示（统一处理公元前/公元 + 无公元 0 年）
 */
export function formatYear(start: number, end?: number): string {
  const fmt = (y: number): string => {
    if (y < 0) return `公元前 ${Math.abs(y)} 年`
    if (y === 0) return `公元 1 年`
    return `公元 ${y} 年`
  }
  if (end && end !== start) {
    return `${fmt(start)} ~ ${fmt(end)}`
  }
  return fmt(start)
}

// ============ API 方法 ============

/** 获取所有历史时期 */
export function getPeriods(): Promise<HistoricalPeriod[]> {
  return request.get('/history/periods')
}

/** 获取指定年份附近的历史时期 */
export function getPeriodByYear(year: number): Promise<HistoricalPeriod | null> {
  return request.get(`/history/periods/year/${year}`)
}

/** 获取所有支持的历史年份列表 */
export function getAvailableYears(): Promise<number[]> {
  return request.get('/history/years')
}

/**
 * 获取指定年份的历史事件
 * 后端会返回该年份附近/精确匹配的事件
 * 返回前会经过 normalizeEvent 归一化
 */
export async function getEventsByYear(year: number): Promise<HistoricalEvent[]> {
  const result: unknown = await request.get('/history/events', { params: { year, per_page: 100 } })

  // 处理后端的 { code, message, data } 包装 + 分页
  let rawItems: RawHistoricalEvent[] = []
  if (result && typeof result === 'object') {
    const obj = result as any
    if (Array.isArray(obj.data)) {
      // 可能是分页格式 { data: [...], current_page, ... } 或直接数组
      rawItems = obj.data
    } else if (Array.isArray(obj)) {
      rawItems = obj
    }
  }

  return rawItems.map(normalizeEvent)
}

/** 获取指定地区的历史事件 */
export async function getEventsByRegion(regionId: number): Promise<HistoricalEvent[]> {
  const result: unknown = await request.get('/history/events', { params: { region: regionId, per_page: 100 } })
  let rawItems: RawHistoricalEvent[] = []
  if (result && typeof result === 'object') {
    const obj = result as any
    if (Array.isArray(obj.data)) rawItems = obj.data
    else if (Array.isArray(obj)) rawItems = obj
  }
  return rawItems.map(normalizeEvent)
}

/** 获取事件详情 */
export async function getEventDetail(id: number): Promise<HistoricalEvent> {
  const result: unknown = await request.get(`/history/events/${id}`)
  if (result && typeof result === 'object') {
    const obj = result as any
    if (obj.data) return normalizeEvent(obj.data)
    return normalizeEvent(obj)
  }
  throw new Error('事件详情加载失败')
}

/** 获取所有地区 */
export function getRegions(): Promise<Region[]> {
  return request.get('/history/regions')
}

/** 获取人物详情 */
export function getPersonDetail(id: number): Promise<HistoricalPerson> {
  return request.get(`/history/people/${id}`)
}

/** 搜索历史事件、人物、地区 */
export function searchHistory(keyword: string): Promise<Record<string, any>> {
  return request.get('/history/search', { params: { q: keyword } })
}

// ============ 历史区域（带 GeoJSON） ============

/** GeoJSON Polygon 几何 */
export interface GeoJSONPolygon {
  type: 'Polygon'
  coordinates: number[][][]     // [[[lng, lat], [lng, lat], ...]]
}

export interface GeoJSONMultiPolygon {
  type: 'MultiPolygon'
  coordinates: number[][][][]   // [[[[lng, lat], ...]]]
}

export type GeoJSONGeometry = GeoJSONPolygon | GeoJSONMultiPolygon

/** 历史区域 */
export interface HistoricalRegion {
  id: number
  name: string
  region_type: 'political_territory' | 'cultural_influence' | 'activity_area' | 'disputed_area'
  start_year: number
  end_year: number
  start_precision?: string
  end_precision?: string
  geometry: GeoJSONGeometry | null
  geometry_type?: string
  control_status: 'controlled' | 'claimed' | 'influenced' | 'disputed' | 'approximate'
  confidence_level: 'exact' | 'high' | 'medium' | 'low' | 'approximate'
  source_reference?: string
  notes?: string
  display_color?: string
  display_opacity: number
  civilization?: { id: number; name: string } | null
  political_entity?: { id: number; name: string; type?: string } | null
}

/** 文明 */
export interface Civilization {
  id: number
  name: string
  name_en?: string
  description?: string
  start_year?: number
  end_year?: number
}

/** 政权 */
export interface PoliticalEntity {
  id: number
  name: string
  name_en?: string
  type?: string
  start_year?: number
  end_year?: number
  civilization?: Civilization
}

/** 获取指定年份有效的历史区域 */
export async function getHistoricalRegionsByYear(year: number): Promise<HistoricalRegion[]> {
  const result: unknown = await request.get('/history/historical-regions', { params: { year } })
  let items: HistoricalRegion[] = []
  if (result && typeof result === 'object') {
    const obj = result as any
    if (Array.isArray(obj.data)) items = obj.data
    else if (Array.isArray(obj)) items = obj
  }
  return items
}

/** 获取所有历史区域（不带年份过滤） */
export async function getAllHistoricalRegions(): Promise<HistoricalRegion[]> {
  const result: unknown = await request.get('/history/historical-regions')
  let items: HistoricalRegion[] = []
  if (result && typeof result === 'object') {
    const obj = result as any
    if (Array.isArray(obj.data)) items = obj.data
    else if (Array.isArray(obj)) items = obj
  }
  return items
}

/** 获取文明列表 */
export function getCivilizations(): Promise<Civilization[]> {
  return request.get('/history/civilizations')
}

/** 获取政权列表 */
export function getPoliticalEntities(): Promise<PoliticalEntity[]> {
  return request.get('/history/political-entities')
}
