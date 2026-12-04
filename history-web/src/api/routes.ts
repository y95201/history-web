import request from './request'

/** 历史路线 API */

export type RouteType =
  | 'travel' | 'migration' | 'military' | 'trade'
  | 'maritime' | 'cultural' | 'diplomatic' | 'exploration' | 'other'

export interface RouteStop {
  id: number
  sequence: number
  place_id: number | null
  name: string
  latitude: number | null
  longitude: number | null
  arrival_year?: number | null
  departure_year?: number | null
  time_precision?: string
  description?: string | null
  evidence_level?: string
  segment_unknown?: boolean
  is_pivot?: boolean
}

export interface HistoricalRoute {
  id: number
  name: string
  original_name?: string | null
  alternative_names?: string[] | null
  route_type: RouteType
  route_type_label: string
  description?: string | null
  historical_background?: string | null
  start_year?: number | null
  end_year?: number | null
  time_precision?: string
  evidence_level: string
  evidence_label: string
  confidence_level: string
  confidence_label: string
  uncertainty_note?: string | null
  display_color: string
  display_width: number
  line_style: 'solid' | 'dashed'
  start_place?: { id: number; name: string; latitude?: number | null; longitude?: number | null } | null
  end_place?: { id: number; name: string; latitude?: number | null; longitude?: number | null } | null
  civilization?: { id: number; name: string } | null
  political_entity?: { id: number; name: string } | null
  source_reference?: { id: number; title: string; author?: string | null; publish_year?: number | null } | null
  stops?: RouteStop[]
  people?: Array<{ id: number; name: string; summary?: string; birth_year?: number | null; death_year?: number | null }>
  events?: Array<{ id: number; name: string; type: string; type_label: string }>
}

/** 路线类型默认颜色（后端未配置时兜底） */
export const ROUTE_TYPE_COLORS: Record<string, string> = {
  travel: '#d4a853',
  migration: '#4fc3c7',
  military: '#c85a54',
  trade: '#e08a3c',
  maritime: '#3a86c8',
  cultural: '#9b7bd4',
  diplomatic: '#6ba86e',
  exploration: '#a87842',
  other: '#8b93a5',
}

/** 获取路线列表（可按年份过滤，不传 year 返回全部） */
export async function getRoutes(params: {
  year?: number
  type?: string
  person_id?: number
  confidence_level?: string
  q?: string
} = {}): Promise<HistoricalRoute[]> {
  const res: any = await request.get('/history/routes', { params })
  const data = res?.data ?? res
  return Array.isArray(data) ? data : []
}

/** 路线详情 */
export async function getRouteDetail(id: number): Promise<HistoricalRoute> {
  const res: any = await request.get(`/history/routes/${id}`)
  return res?.data ?? res
}

/** 人物相关路线 */
export async function getPersonRoutes(personId: number): Promise<HistoricalRoute[]> {
  const res: any = await request.get(`/history/people/${personId}/routes`)
  const data = res?.data ?? res
  return Array.isArray(data) ? data : []
}

/** 年份显示 */
export function routeYearText(route: HistoricalRoute): string {
  const f = (y?: number | null) => (y == null ? '?' : y < 0 ? `前${Math.abs(y)}` : String(y))
  if (route.start_year == null && route.end_year == null) return '年代不详'
  if (route.start_year === route.end_year) return `${f(route.start_year)}年`
  return `${f(route.start_year)} — ${f(route.end_year)}`
}
