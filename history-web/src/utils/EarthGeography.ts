/**
 * EarthGeography — History Atlas 地理坐标系统（单一数据源）
 *
 * 本模块封装所有「经纬度 ↔ 三维坐标」转换、地理标记创建、纹理校准逻辑。
 * 整个项目的地球相关组件必须从这里引用转换函数，禁止自行实现经纬度转换。
 *
 * 设计原则：
 *   1. Three.js SphereGeometry 默认使用等经纬度 UV 映射（equirectangular）
 *      - u = (lng + 180) / 360    → 0° 本初子午线在 u=0.5，180° 在 u=1.0
 *      - v = (90 - lat) / 180     → 北极 v=0，南极 v=1
 *
 *   2. 标准球面坐标约定（与 SphereGeometry 对齐）：
 *      - phi   = (90 - lat) × π/180   — 极角，从 +Y 轴向下量
 *      - theta = (lng + 180) × π/180  — 水平角，默认起始在 -X 方向
 *        → 这让本初子午线 (lng=0°) 落在 theta=π（非洲位置）
 *        → 东经 (lng>0°) 落在 theta>π（逆时针方向）
 *        → 西经 (lng<0°) 落在 theta<π（顺时针方向）
 *        → 国际日期变更线 (lng=±180°) 落在 theta=0 或 2π
 *
 *   3. THREE.Vector3 输出在地球本地坐标系下（EarthGroup 的子空间）：
 *      - x = -r × sin(phi) × cos(theta)
 *      - y =  r × cos(phi)                 — 北极 +Y，南极 -Y
 *      - z =  r × sin(phi) × sin(theta)
 *
 * 校准点（用于验证纹理与坐标对齐）：
 *   北京   39.9°N, 116.4°E  → 亚洲东部，纹理上应该在太平洋西岸
 *   伦敦   51.5°N,  -0.1°W  → 本初子午线附近，西欧
 *   纽约   40.7°N, -74.0°W  → 北美东岸
 *   开罗   30.0°N,  31.2°E  → 北非尼罗河谷
 */

import * as THREE from 'three'

/**
 * History Atlas 地球的标准半径。所有模块共享此值。
 * 若要调整地球大小，只改这里一个数字。
 */
export const EARTH_RADIUS = 2.0

/**
 * 地理标记在地球表面上的偏移量（防止 z-fighting）。
 * 默认 0.015，约为地球半径的 0.75%。
 */
export const MARKER_SURFACE_OFFSET = 0.015

/**
 * 纹理与坐标校准：四个城市的预期位置（调试用）
 */
export const GEO_CALIBRATION_POINTS = [
  { name: '北京',   lat: 39.9,  lng: 116.4,  description: '东亚，亚洲东部' },
  { name: '伦敦',   lat: 51.5,  lng: -0.1,   description: '西欧，本初子午线附近' },
  { name: '纽约',   lat: 40.7,  lng: -74.0,  description: '北美东岸' },
  { name: '开罗',   lat: 30.0,  lng: 31.2,   description: '北非尼罗河谷' },
] as const

/**
 * 经纬度 → Three.js 球面坐标（地球本地坐标系）
 *
 * @param latitude  纬度（北纬为正，南纬为负）
 * @param longitude 经度（东经为正，西经为负）
 * @param radius    地球半径（默认 EARTH_RADIUS）
 * @returns Three.js Vector3 — 地球本地坐标系下的 3D 位置
 */
export function latLngToVector3(
  latitude: number,
  longitude: number,
  radius: number = EARTH_RADIUS,
): THREE.Vector3 {
  const lat = clamp(latitude, -90, 90)
  const lng = wrapLongitude(longitude)

  const phi = (90 - lat) * (Math.PI / 180)
  const theta = (lng + 180) * (Math.PI / 180)

  return new THREE.Vector3(
    -radius * Math.sin(phi) * Math.cos(theta),
    radius * Math.cos(phi),
    radius * Math.sin(phi) * Math.sin(theta),
  )
}

/**
 * UV 坐标 → 经纬度（反向转换，调试用）
 * @param u 水平 UV (0-1)
 * @param v 垂直 UV (0-1)
 */
export function uvToLatLng(u: number, v: number): { lat: number; lng: number } {
  const lat = 90 - v * 180
  const lng = u * 360 - 180
  return { lat, lng }
}

/**
 * 调试：计算并打印校准点在当前坐标系下的位置
 */
export function printCalibrationPoints(radius: number = EARTH_RADIUS): void {
  console.groupCollapsed('🌍 History Atlas 地理坐标校准点')
  for (const p of GEO_CALIBRATION_POINTS) {
    const v = latLngToVector3(p.lat, p.lng, radius)
    const r = Math.sqrt(v.x * v.x + v.y * v.y + v.z * v.z)
    console.log(
      `${p.name} (${p.lat}°N, ${p.lng}°E) → x=${v.x.toFixed(3)}, y=${v.y.toFixed(3)}, z=${v.z.toFixed(3)} | |v|=${r.toFixed(3)}`,
    )
  }
  console.groupEnd()
}

/** 工具：数值夹取 */
function clamp(v: number, min: number, max: number): number {
  return Math.max(min, Math.min(max, v))
}

/** 工具：经度归一化到 [-180, 180) */
function wrapLongitude(lng: number): number {
  let wrapped = ((lng + 180) % 360) - 180
  if (wrapped < -180) wrapped += 360
  return wrapped
}

// ==================== 路线路径（大圆插值） ====================

export interface RoutePathResult {
  /** 全部采样点（按行进顺序） */
  points: THREE.Vector3[]
  /** 连续线段分组：[{ start, count }]，start 为 points 下标 */
  legs: Array<{ start: number; count: number }>
  /** 每个停靠点在 points 中的下标 */
  stopIndices: number[]
}

/**
 * 两个球面单位向量之间的大圆插值。
 * 使用 slerp 公式，保证插值点始终落在球面上，不会穿过地球内部。
 */
export function interpolateGreatCircle(
  from: THREE.Vector3,
  to: THREE.Vector3,
  segments: number,
): THREE.Vector3[] {
  const out: THREE.Vector3[] = []
  const a = from.clone().normalize()
  const b = to.clone().normalize()
  const dot = Math.min(1, Math.max(-1, a.dot(b)))
  const angle = Math.acos(dot)

  if (angle < 1e-6) {
    return [from.clone()]
  }

  const sinAngle = Math.sin(angle)
  for (let i = 0; i <= segments; i++) {
    const t = i / segments
    const wa = Math.sin((1 - t) * angle) / sinAngle
    const wb = Math.sin(t * angle) / sinAngle
    out.push(
      new THREE.Vector3(
        a.x * wa + b.x * wb,
        a.y * wa + b.y * wb,
        a.z * wa + b.z * wb,
      ).normalize().multiplyScalar(from.length()),
    )
  }
  return out
}

/**
 * 根据路线节点构建球面路径。
 *
 * - 相邻节点之间做球面大圆插值（贴合地表，不穿地心）
 * - segment_unknown = true 的节点会开启新的一段，不与上一节点连接
 * - 如果节点数 < 2，返回单点路径
 */
export function buildRoutePath(
  stops: Array<{ latitude?: number | null; longitude?: number | null; segment_unknown?: boolean }>,
  radius: number = EARTH_RADIUS,
  surfaceOffset: number = 0.02,
  segmentsPerLeg = 32,
): RoutePathResult {
  const r = radius + surfaceOffset
  const points: THREE.Vector3[] = []
  const legs: Array<{ start: number; count: number }> = []
  const stopIndices: number[] = []

  let prevVec: THREE.Vector3 | null = null

  for (let i = 0; i < stops.length; i++) {
    const s = stops[i]
    if (s.latitude == null || s.longitude == null) continue
    const vec = latLngToVector3(s.latitude, s.longitude, r)

    if (prevVec === null || s.segment_unknown) {
      // 新的一段
      points.push(vec)
      legs.push({ start: points.length - 1, count: 1 })
      stopIndices.push(points.length - 1)
    } else {
      const sub = interpolateGreatCircle(prevVec, vec, segmentsPerLeg)
      const start = points.length
      // 跳过 t=0 重复点
      for (let k = 1; k < sub.length; k++) points.push(sub[k])
      legs[legs.length - 1].count += points.length - start
      stopIndices.push(points.length - 1)
    }

    prevVec = vec
  }

  return { points, legs, stopIndices }
}

/** 由点集构建 BufferGeometry */
export function buildLineGeometry(points: THREE.Vector3[], start = 0, count = points.length): THREE.BufferGeometry {
  const geo = new THREE.BufferGeometry()
  const arr = new Float32Array(count * 3)
  for (let i = 0; i < count; i++) {
    const p = points[start + i]
    arr[i * 3] = p.x
    arr[i * 3 + 1] = p.y
    arr[i * 3 + 2] = p.z
  }
  geo.setAttribute('position', new THREE.BufferAttribute(arr, 3))
  return geo
}

// ==================== 地理标记工厂 ====================

/** 地理标记的可选视觉配置 */
export interface GeographicMarkerConfig {
  size?: number           // 核心球体半径（世界单位）
  color?: number          // 核心颜色
  emissive?: number       // 自发光颜色
  glowSize?: number       // 外光晕 Sprite 缩放
  withRing?: boolean      // 是否有脉冲环
}

const DEFAULT_MARKER_CONFIG: GeographicMarkerConfig = {
  size: 0.055,
  color: 0xffcc33,
  emissive: 0xff9900,
  glowSize: 0.75,
  withRing: true,
}

/**
 * 创建一个地理标记，并精确定位到经纬度对应的地球表面。
 *
 * 标记的 position 直接设置为地球本地坐标系下的球面坐标，
 * 将其加入 EarthGroup 后会自动继承地球旋转 —— 无需每帧手动重算位置。
 *
 * @param latitude    纬度
 * @param longitude   经度
 * @param data        任意关联数据（挂在 userData.data 上）
 * @param config      可选视觉配置
 * @param radius      地球半径
 */
export function createGeographicMarker(
  latitude: number,
  longitude: number,
  data: unknown = null,
  config: GeographicMarkerConfig = {},
  radius: number = EARTH_RADIUS,
): THREE.Group | null {
  if (!latitude || !longitude) return null

  const cfg = { ...DEFAULT_MARKER_CONFIG, ...config }

  const group = new THREE.Group()

  // === 核心球体 ===
  const sphereGeo = new THREE.SphereGeometry(cfg.size!, 18, 18)
  const sphereMat = new THREE.MeshStandardMaterial({
    color: cfg.color,
    emissive: cfg.emissive,
    emissiveIntensity: 0.4,
    roughness: 0.3,
    metalness: 0.2,
    depthTest: true,
    depthWrite: true,
  })
  const sphere = new THREE.Mesh(sphereGeo, sphereMat)
  group.add(sphere)

  // === 外光晕 Sprite（始终面向摄像机，但受 depthTest 约束会被地球背面遮挡）===
  const glowTex = createGlowTexture(256, cfg.color!)
  const glowMat = new THREE.SpriteMaterial({
    map: glowTex,
    transparent: true,
    depthWrite: false,
    depthTest: true,    // 关键：地球背面时被遮挡
    blending: THREE.AdditiveBlending,
  })
  const glow = new THREE.Sprite(glowMat)
  glow.scale.set(cfg.glowSize!, cfg.glowSize!, 1)
  group.add(glow)

  // === 脉冲环 Sprite ===
  let ring: THREE.Sprite | null = null
  if (cfg.withRing) {
    const ringCanvas = document.createElement('canvas')
    ringCanvas.width = 128
    ringCanvas.height = 128
    const rctx = ringCanvas.getContext('2d')!
    rctx.strokeStyle = hexToRgba(cfg.color!, 0.7)
    rctx.lineWidth = 3
    rctx.beginPath()
    rctx.arc(64, 64, 32, 0, Math.PI * 2)
    rctx.stroke()
    const ringTex = new THREE.CanvasTexture(ringCanvas)
    const ringMat = new THREE.SpriteMaterial({
      map: ringTex,
      transparent: true,
      depthWrite: false,
      depthTest: true,
      blending: THREE.AdditiveBlending,
    })
    ring = new THREE.Sprite(ringMat)
    ring.scale.set(0.3, 0.3, 1)
    group.add(ring)
  }

  // === 定位到地球表面（地球本地坐标系）===
  const surfacePos = latLngToVector3(latitude, longitude, radius + MARKER_SURFACE_OFFSET)
  group.position.copy(surfacePos)

  // userData 保存业务数据引用
  group.userData = {
    data,
    latitude,
    longitude,
    sphere,
    glow,
    ring,
  }

  return group
}

/**
 * 批量创建地理标记。输入数组里每项可以是任何对象（只要能提供 lat/lng 字段）。
 *
 * 输入约定：数组元素包含 { latitude, longitude, ... } 字段，与 HistoricalEvent 模型对齐。
 */
export function createGeographicMarkers(
  items: Array<{ latitude?: number | null; longitude?: number | null; [k: string]: unknown }>,
  radius: number = EARTH_RADIUS,
): THREE.Group[] {
  const markers: THREE.Group[] = []
  for (const item of items) {
    if (item.latitude && item.longitude) {
      const marker = createGeographicMarker(
        item.latitude,
        item.longitude,
        item,
        undefined,
        radius,
      )
      if (marker) markers.push(marker)
    }
  }
  return markers
}

// ==================== 内部工具 ====================

/** 创建径向渐变的光晕 Sprite 纹理 */
function createGlowTexture(size: number, colorHex: number): THREE.CanvasTexture {
  const canvas = document.createElement('canvas')
  canvas.width = size
  canvas.height = size
  const ctx = canvas.getContext('2d')!

  const center = size / 2
  const grad = ctx.createRadialGradient(center, center, 0, center, center, center)
  grad.addColorStop(0, hexToRgba(colorHex, 0.95))
  grad.addColorStop(0.12, hexToRgba(colorHex, 0.55))
  grad.addColorStop(0.45, hexToRgba(colorHex, 0.2))
  grad.addColorStop(1, hexToRgba(colorHex, 0))

  ctx.fillStyle = grad
  ctx.fillRect(0, 0, size, size)

  return new THREE.CanvasTexture(canvas)
}

function hexToRgba(hex: number, alpha: number): string {
  const r = (hex >> 16) & 0xff
  const g = (hex >> 8) & 0xff
  const b = hex & 0xff
  return `rgba(${r}, ${g}, ${b}, ${alpha})`
}

// ==================== GeoJSON → 球面几何体 ====================
// 核心思路：GeoJSON 的每个 (lng, lat) 顶点直接投到球面 → 扇形三角剖分 → 天然贴合球面

/**
 * GeoJSON Polygon → 球面 BufferGeometry（带 UV，用于填充）
 *
 * 简化多边形（< 20 顶点）用扇形三角剖分：以第一个顶点为共享扇心，
 * 把 N 顶点多边形拆成 N-2 个三角形。每个顶点直接用 latLngToVector3 投到球面。
 * 这样天然贴合球面，不需要 earcut 等平面三角剖分库。
 *
 * @param ring GeoJSON coordinates 的外环（[[lng,lat], ...]）
 * @param radius  地球半径
 * @param surfaceOffset  区域层在地表上方的高度（防 z-fighting）
 */
export function geoJsonPolygonToSphereGeometry(
  ring: number[][],
  radius: number = EARTH_RADIUS,
  surfaceOffset: number = 0.02,
): THREE.BufferGeometry {
  const r = radius + surfaceOffset

  // 顶点：每个 [lng, lat] → 球面坐标
  const verts: THREE.Vector3[] = ring.map(([lng, lat]) => latLngToVector3(lat, lng, r))

  // 扇形三角剖分（从第二个顶点开始）
  const indices: number[] = []
  for (let i = 1; i < verts.length - 1; i++) {
    indices.push(0, i, i + 1)
  }

  // 检查最后一个三角形方向是否为逆时针（确保法线朝外）
  // 如果法线朝内，反转 index 顺序
  const v0 = verts[0], v1 = verts[1], v2 = verts[2]
  const cross = new THREE.Vector3().subVectors(v1, v0).cross(new THREE.Vector3().subVectors(v2, v0))
  // 叉积应该和 v0 同方向（因为 v0 是球面上的点，向外）
  if (cross.dot(v0) < 0) {
    // 法线朝内，反转三角形顺序
    for (let i = 1; i < verts.length - 1; i++) {
      const idx = (i - 1) * 3
      ;[indices[idx + 1], indices[idx + 2]] = [indices[idx + 2], indices[idx + 1]]
    }
  }

  const geometry = new THREE.BufferGeometry()
  geometry.setAttribute(
    'position',
    new THREE.Float32BufferAttribute(
      verts.flatMap((v) => [v.x, v.y, v.z]),
      3,
    ),
  )
  geometry.setIndex(indices)
  geometry.computeVertexNormals()

  return geometry
}

/**
 * GeoJSON Polygon → 边界线 Geometry（用 LineSegments 描边）
 */
export function geoJsonPolygonToLineGeometry(
  ring: number[][],
  radius: number = EARTH_RADIUS,
  surfaceOffset: number = 0.025,
): THREE.BufferGeometry {
  const r = radius + surfaceOffset
  const verts: THREE.Vector3[] = ring.map(([lng, lat]) => latLngToVector3(lat, lng, r))

  const positions = new Float32Array(verts.length * 3)
  for (let i = 0; i < verts.length; i++) {
    positions[i * 3] = verts[i].x
    positions[i * 3 + 1] = verts[i].y
    positions[i * 3 + 2] = verts[i].z
  }

  const geometry = new THREE.BufferGeometry()
  geometry.setAttribute('position', new THREE.BufferAttribute(positions, 3))
  return geometry
}

/**
 * 完整的 GeoJSONGeometry → 一个或多个 THREE.Mesh（填充+边界）
 *
 * 对 MultiPolygon 支持：每个子 Polygon 独立渲染。
 * 返回的 Mesh 都是 EarthGroup 本地坐标系，可以直接 add 到 EarthGroup 的子 Group 里。
 */
export interface RegionMeshBundle {
  /** 半透明填充 Mesh（可点击） */
  fill: THREE.Mesh
  /** 边界线 Line */
  border: THREE.Line
}

export interface RegionBuildOptions {
  color?: string       // hex 字符串，例如 '#d4a853'
  opacity?: number     // 0-1
  radius?: number
  surfaceOffset?: number
}

const DEFAULT_REGION_OPTS: Required<RegionBuildOptions> = {
  color: '#88aacc',
  opacity: 0.35,
  radius: EARTH_RADIUS,
  surfaceOffset: 0.025,
}

export function buildRegionMeshes(
  geometry: any,   // GeoJSON Polygon 或 MultiPolygon geometry 对象
  options: RegionBuildOptions = {},
): RegionMeshBundle[] {
  const opts = { ...DEFAULT_REGION_OPTS, ...options }
  const bundles: RegionMeshBundle[] = []

  if (!geometry || !geometry.type) return bundles

  const colorHex = parseInt(opts.color.replace('#', ''), 16)
  const isMulti = geometry.type === 'MultiPolygon'
  // MultiPolygon: coordinates 层级 [[[[lng,lat], ...]]]
  // Polygon:       coordinates 层级 [[[lng,lat], ...]]
  const rings = isMulti
    ? (geometry.coordinates as number[][][][]).map((polygon) => polygon[0])
    : [geometry.coordinates[0] as number[][]]

  for (const ring of rings) {
    if (ring.length < 3) continue // 跳过无效多边形

    // 填充几何体
    const fillGeo = geoJsonPolygonToSphereGeometry(ring, opts.radius, opts.surfaceOffset)
    const fillMat = new THREE.MeshStandardMaterial({
      color: colorHex,
      transparent: true,
      opacity: opts.opacity,
      roughness: 0.9,
      metalness: 0.0,
      depthTest: true,
      depthWrite: false,     // 让半透明层不遮挡自身
      side: THREE.DoubleSide, // 球面三角形很小，允许双面避免某些角度边缘消失
    })
    const fillMesh = new THREE.Mesh(fillGeo, fillMat)

    // 边界线
    const lineGeo = geoJsonPolygonToLineGeometry(ring, opts.radius, opts.surfaceOffset + 0.005)
    const lineMat = new THREE.LineBasicMaterial({
      color: colorHex,
      transparent: true,
      opacity: Math.min(opts.opacity + 0.35, 0.9),
      depthTest: true,
      depthWrite: false,
      linewidth: 2,
    })
    const borderLine = new THREE.Line(lineGeo, lineMat)

    bundles.push({ fill: fillMesh, border: borderLine })
  }

  return bundles
}
