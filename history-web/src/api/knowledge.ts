import request from './request'

/**
 * 知识关系 / 知识图谱 API
 */

// ============ 类型 ============

export type EntityType = 'person' | 'place' | 'work' | 'event' | 'civilization' | 'political_entity' | 'region' | 'route'

/** 图谱节点 */
export interface GraphNode {
  key: string          // `${type}:${id}`
  id: number
  type: EntityType
  type_label: string
  name: string
  summary?: string | null
  time?: string | null
  route?: string | null
}

/** 图谱连线 */
export interface GraphEdge {
  id: string
  source: string
  target: string
  relation_type: string
  label: string
  confidence_level: string
  confidence_label: string
  description?: string | null
  source_note?: string | null
  source_reference?: { id: number; title: string; author?: string | null; url?: string | null } | null
  start_year?: number | null
  end_year?: number | null
}

export interface SourceReferenceBrief {
  id: number
  title: string
  author?: string | null
  url?: string | null
  publish_year?: number | null
}

/** 一条关系（展示用） */
export interface RelationItem {
  relation_id: number
  direction: 'in' | 'out'
  relation_type: string
  relation_label: string
  confidence_level: string
  confidence_label: string
  description?: string | null
  source_note?: string | null
  source_reference?: SourceReferenceBrief | null
  start_year?: number | null
  end_year?: number | null
  time_precision?: string
  other: GraphNode
}

/** 按实体类型分组的关系 */
export interface RelationGroup {
  type: EntityType
  label: string
  items: RelationItem[]
}

export interface KnowledgeEntityResponse {
  entity_type: EntityType
  entity_type_label: string
  entity: GraphNode
  relations: RelationItem[]
  groups: RelationGroup[]
  meta: {
    relation_types: Record<string, string>
    confidence_levels: Record<string, string>
    entity_types: Record<string, string>
  }
}

export interface KnowledgeGraphResponse {
  center: string
  nodes: GraphNode[]
  edges: GraphEdge[]
  truncated: boolean
  meta: {
    entity_types: Record<string, string>
    relation_types: Record<string, string>
    confidence_levels: Record<string, string>
  }
}

export interface KnowledgeMeta {
  entity_types: Record<string, string>
  relation_types: Record<string, string>
  confidence_levels: Record<string, string>
  entity_routes: Record<string, string>
}

// ============ API 方法 ============

/** 字典（实体类型 / 关系类型 / 可信度） */
export function getKnowledgeMeta(): Promise<KnowledgeMeta> {
  return request.get('/knowledge/meta')
}

/** 实体详情 + 直接关系（按类型分组） */
export function getKnowledgeEntity(
  type: EntityType,
  id: number,
  year?: number,
): Promise<KnowledgeEntityResponse> {
  return request.get(`/knowledge/entity/${type}/${id}`, { params: year ? { year } : {} })
}

/** 知识图谱（中心 + 邻居） */
export function getKnowledgeGraph(
  type: EntityType,
  id: number,
  options: { depth?: number; limit?: number; types?: string[]; year?: number } = {},
): Promise<KnowledgeGraphResponse> {
  return request.get(`/knowledge/graph/${type}/${id}`, {
    params: {
      depth: options.depth ?? 1,
      limit: options.limit ?? 30,
      ...(options.types?.length ? { types: options.types.join(',') } : {}),
      ...(options.year ? { year: options.year } : {}),
    },
  })
}

/** 关系列表 */
export function getKnowledgeRelations(params: Record<string, unknown> = {}): Promise<any> {
  return request.get('/knowledge/relations', { params })
}

// ============ 实体类型相关的详情接口 ============

export interface PlaceDetail {
  id: number
  name: string
  name_en?: string | null
  original_name?: string | null
  alternative_names?: string[] | null
  place_type?: string | null
  latitude?: number | null
  longitude?: number | null
  modern_location?: string | null
  historical_region?: string | null
  description?: string | null
  historical_significance?: string | null
  founded_year?: number | null
  destroyed_year?: number | null
  start_year?: number | null
  end_year?: number | null
  civilization?: { id: number; name: string } | null
  political_entity?: { id: number; name: string } | null
}

export interface WorkDetail {
  id: number
  title: string
  title_en?: string | null
  original_title?: string | null
  alternative_titles?: string[] | null
  work_type?: string
  created_year?: number | null
  creation_start_year?: number | null
  creation_end_year?: number | null
  creator_display?: string | null
  origin_location?: string | null
  description?: string | null
  content?: string | null
  license?: string | null
  copyright_status?: string | null
  civilization?: { id: number; name: string } | null
  people?: Array<{ id: number; name: string; pivot?: { role?: string } }>
}

export interface PersonDetail {
  id: number
  name: string
  name_en?: string | null
  original_name?: string | null
  other_names?: string | null
  alternative_names?: string[] | null
  gender?: string | null
  birth_year?: number | null
  death_year?: number | null
  birth_year_precision?: string
  death_year_precision?: string
  birth_place?: string | null
  occupation?: string | null
  category?: string | null
  summary?: string | null
  biography?: string | null
  civilization?: { id: number; name: string } | null
  political_entity?: { id: number; name: string } | null
  events?: Array<{ id: number; title: string; start_year?: number }>
  works?: Array<{ id: number; title: string; work_type?: string }>
}

export function getPersonDetail(id: number): Promise<PersonDetail> {
  return request.get(`/history/people/${id}`)
}

export function getPlaceDetail(id: number): Promise<PlaceDetail> {
  return request.get(`/history/places/${id}`)
}

export function getWorkDetail(id: number): Promise<WorkDetail> {
  return request.get(`/history/works/${id}`)
}

// ============ 工具函数 ============

/** 年份格式化（公元前 / 公元） */
export function formatYear(y?: number | null): string {
  if (y === null || y === undefined) return '不详'
  if (y < 0) return `公元前 ${Math.abs(y)} 年`
  if (y === 0) return '公元 1 年'
  return `公元 ${y} 年`
}

/** 时间范围格式化 */
export function formatRange(start?: number | null, end?: number | null): string {
  if (start == null && end == null) return '时间不详'
  if (start != null && end != null && start !== end) {
    return `${formatYear(start)} — ${formatYear(end)}`
  }
  return formatYear(start ?? end)
}

/** 实体详情路由 */
export function entityRoute(node: { type: string; id: number }): string {
  switch (node.type) {
    case 'person': return `/person/${node.id}`
    case 'place': return `/place/${node.id}`
    case 'work': return `/work/${node.id}`
    case 'event': return `/event/${node.id}`
    case 'route': return `/route/${node.id}`
    default: return `/graph/${node.type}/${node.id}`
  }
}

/** 实体类型颜色（图谱 + 图例） */
export const ENTITY_COLORS: Record<string, string> = {
  person: '#d4a853',
  place: '#5ba8a0',
  work: '#9b7bd4',
  event: '#c85a54',
  civilization: '#6ba86e',
  political_entity: '#4a86c8',
  region: '#a87842',
  route: '#e08a3c',
}
