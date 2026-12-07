<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted, watch, shallowRef } from 'vue'
import * as THREE from 'three'
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js'
import { useHistoryStore } from '@/stores/history'
import type { HistoricalEvent } from '@/api/history'
import { useRouter } from 'vue-router'
// ===== 单一数据源：所有地理坐标转换、标记创建都从这里引入 =====
import {
  EARTH_RADIUS,
  latLngToVector3,
  createGeographicMarker,
  printCalibrationPoints,
  buildRegionMeshes,
  buildRoutePath,
  buildLineGeometry,
} from '@/utils/EarthGeography'
import { formatYear } from '@/api/history'
import type { HistoricalRegion } from '@/api/history'
import { routeYearText } from '@/api/routes'
import type { HistoricalRoute, RouteStop } from '@/api/routes'

const historyStore = useHistoryStore()
const router = useRouter()

// 外部定位请求（例如从地点/事件详情页跳回首页时定位到对应经纬度）
const props = withDefaults(
  defineProps<{
    focusLat?: number | string | null
    focusLng?: number | string | null
    focusName?: string
    routeId?: number | string | null
    autoplay?: string
  }>(),
  { focusLat: null, focusLng: null, focusName: '', routeId: null, autoplay: '0' },
)

const focusLabel = ref('')

const containerRef = ref<HTMLDivElement | null>(null)
const loadingProgress = ref(0)
const loadError = ref<string | null>(null)

// ===== Tooltip（HTML overlay 层，不进入 Three.js 场景）=====
const tooltipVisible = ref(false)
const tooltipText = ref('')
const tooltipX = ref(0)
const tooltipY = ref(0)
let hoveredMarker: THREE.Group | null = null

const scene = shallowRef<THREE.Scene>()
const camera = shallowRef<THREE.PerspectiveCamera>()
const sunLightRef = shallowRef<THREE.DirectionalLight>()
const renderer = shallowRef<THREE.WebGLRenderer>()
const controls = shallowRef<OrbitControls>()

// ===== 统一地球组 =====
// EarthGroup 挂载所有地球相关对象，统一控制旋转
const earthGroup = shallowRef<THREE.Group>()
const globe = shallowRef<THREE.Mesh>()
const clouds = shallowRef<THREE.Mesh>()
const atmosphere = shallowRef<THREE.Mesh>()
const regionLayer = shallowRef<THREE.Group>()  // 历史区域层（在 Globe 之上、Markers 之下）
const routeLayer = shallowRef<THREE.Group>()   // 历史路线层
const markerGroup = shallowRef<THREE.Group>()

// ===== 路线播放状态 =====
interface RouteObject {
  route: HistoricalRoute
  group: THREE.Group
  lines: Array<{ line: THREE.Line; glow: THREE.Line; start: number; count: number }>
  points: THREE.Vector3[]
  stopIndices: number[]
  stopMeshes: THREE.Object3D[]
}
let routeObjects: RouteObject[] = []
let routeCursor: THREE.Mesh | null = null

const selectedRoute = ref<HistoricalRoute | null>(null)
const routePanelOpen = ref(false)
const isPlaying = ref(false)
const playProgress = ref(0)
const playSpeed = ref(1)
const currentStopIdx = ref(0)

const raycaster = new THREE.Raycaster()
const mouse = new THREE.Vector2()
const clock = new THREE.Clock()

let animationId = 0
let texturesLoaded = 0
const TOTAL_TEXTURES = 4

// ============ 纹理资源（Three.js 官方示例，公开授权，已随项目本地打包）============
const TEXTURE_BASE = `${import.meta.env.BASE_URL}textures/`
const TEXTURE_URLS = {
  earthMap: `${TEXTURE_BASE}earth_atmos_2048.jpg`,
  earthNormal: `${TEXTURE_BASE}earth_normal_2048.jpg`,
  clouds: `${TEXTURE_BASE}earth_clouds_1024.png`,
  specular: `${TEXTURE_BASE}earth_specular_2048.jpg`,
}

function loadTexture(url: string): Promise<THREE.Texture> {
  return new Promise((resolve, reject) => {
    const loader = new THREE.TextureLoader()
    loader.crossOrigin = 'anonymous'
    loader.load(
      url,
      (tex) => {
        tex.colorSpace = THREE.SRGBColorSpace
        tex.anisotropy = renderer.value?.capabilities.getMaxAnisotropy() ?? 4
        tex.minFilter = THREE.LinearMipmapLinearFilter
        tex.magFilter = THREE.LinearFilter
        texturesLoaded++
        loadingProgress.value = Math.round((texturesLoaded / TOTAL_TEXTURES) * 100)
        resolve(tex)
      },
      undefined,
      (err) => {
        console.warn('纹理加载失败:', url, err)
        reject(err)
      },
    )
  })
}

async function initScene() {
  if (!containerRef.value) return

  const w = containerRef.value.clientWidth
  const h = containerRef.value.clientHeight

  // ===== 场景 =====
  scene.value = new THREE.Scene()
  scene.value.background = new THREE.Color(0x05070d)

  // ===== 相机 =====
  camera.value = new THREE.PerspectiveCamera(45, w / h, 0.1, 1000)
  camera.value.position.set(0, 1.5, 5.5)
  camera.value.lookAt(0, 0, 0)

  // ===== 渲染器 =====
  renderer.value = new THREE.WebGLRenderer({ antialias: true })
  renderer.value.setSize(w, h)
  renderer.value.setPixelRatio(Math.min(window.devicePixelRatio, 2))
  renderer.value.outputColorSpace = THREE.SRGBColorSpace
  renderer.value.toneMapping = THREE.ACESFilmicToneMapping
  renderer.value.toneMappingExposure = 1.25
  renderer.value.shadowMap.enabled = false
  containerRef.value.appendChild(renderer.value.domElement)

  // ===== OrbitControls =====
  controls.value = new OrbitControls(camera.value, renderer.value.domElement)
  controls.value.enableDamping = true
  controls.value.dampingFactor = 0.08
  controls.value.minDistance = 3.2
  controls.value.maxDistance = 15
  controls.value.rotateSpeed = 0.5
  controls.value.zoomSpeed = 0.8
  controls.value.enablePan = false
  controls.value.minPolarAngle = 0.1
  controls.value.maxPolarAngle = Math.PI - 0.1
  controls.value.autoRotate = false // 自动旋转由 animate() 控制
  controls.value.autoRotateSpeed = 0.3

  // ===== 光照（关键：让地球明亮清晰）=====
  // 主光源：太阳光（暖白色，强度足够照亮整个正面）
  const sunLight = new THREE.DirectionalLight(0xfff1d0, 2.8)
  sunLight.position.set(5, 3, 4)
  scene.value.add(sunLight)
  sunLightRef.value = sunLight

  // 环境光：保证背光面也能看清大陆轮廓（否则转到夜面整颗地球发黑）
  scene.value.add(new THREE.AmbientLight(0xffffff, 0.45))

  // 半球光：天蓝色 + 地面暖色，替代纯 Ambient 让背光面有自然色调
  const hemiLight = new THREE.HemisphereLight(0x88bbff, 0x334422, 0.75)
  scene.value.add(hemiLight)

  // 弱补光
  const fillLight = new THREE.DirectionalLight(0x446688, 0.35)
  fillLight.position.set(-4, 1, -3)
  scene.value.add(fillLight)

  // ===== EarthGroup（统一旋转控制）=====
  earthGroup.value = new THREE.Group()
  scene.value.add(earthGroup.value)

  // 校准点：打印四个城市的预期三维坐标，验证纹理方向正确
  printCalibrationPoints(EARTH_RADIUS)

  // ===== 加载纹理 =====
  let earthMap: THREE.Texture | null = null,
    earthNormal: THREE.Texture | null = null,
    cloudTex: THREE.Texture | null = null,
    specularTex: THREE.Texture | null = null

  try {
    ;[earthMap, earthNormal, cloudTex, specularTex] = await Promise.all([
      loadTexture(TEXTURE_URLS.earthMap),
      loadTexture(TEXTURE_URLS.earthNormal),
      loadTexture(TEXTURE_URLS.clouds),
      loadTexture(TEXTURE_URLS.specular),
    ])
  } catch (err) {
    console.error('纹理加载错误:', err)
    loadError.value = '地球纹理加载失败'
  }

  // ===== 地球主体 =====
  const earthGeo = new THREE.SphereGeometry(EARTH_RADIUS, 96, 96)
  const earthMat = new THREE.MeshStandardMaterial({
    map: earthMap ?? undefined,
    normalMap: earthNormal ?? undefined,
    normalScale: new THREE.Vector2(0.6, 0.6),
    roughnessMap: specularTex ?? undefined, // specularMap 让陆地粗糙/海洋反光
    roughness: 0.85,
    metalness: 0.0,
    bumpMap: earthNormal ?? undefined,
    bumpScale: 0.02,
    // 纹理加载失败时兜底为深蓝色，避免整颗地球变成纯黑
    color: earthMap ? 0xffffff : 0x1b3f7a,
    emissive: earthMap ? 0x000000 : 0x0a1a33,
    emissiveIntensity: earthMap ? 0 : 0.6,
  })

  globe.value = new THREE.Mesh(earthGeo, earthMat)
  earthGroup.value.add(globe.value)

  // ===== 云层（在 EarthGroup 中 → 跟随地球旋转，但用独立 rotation 做差速）=====
  if (cloudTex) {
    const cloudGeo = new THREE.SphereGeometry(EARTH_RADIUS * 1.01, 96, 96)
    const cloudMat = new THREE.MeshStandardMaterial({
      map: cloudTex,
      transparent: true,
      opacity: 0.65,
      depthWrite: false,
      roughness: 1.0,
      metalness: 0.0,
    })
    clouds.value = new THREE.Mesh(cloudGeo, cloudMat)
    // 差速旋转：云层有独立的 rotation.y
    clouds.value.rotation.y = earthGroup.value.rotation.y
    earthGroup.value.add(clouds.value)
  }

  // ===== 大气层光晕（菲涅尔 Shader）=====
  atmosphere.value = createAtmosphere(EARTH_RADIUS)
  if (atmosphere.value) earthGroup.value.add(atmosphere.value)

  // ===== 历史区域层（在 Globe 之上、Markers 之下 → 让事件点始终可见）=====
  regionLayer.value = new THREE.Group()
  earthGroup.value.add(regionLayer.value)

  // ===== 历史路线层（区域之上、事件标记之下）=====
  routeLayer.value = new THREE.Group()
  earthGroup.value.add(routeLayer.value)

  // ===== 历史事件标记（在 EarthGroup 中 → 自动跟随旋转）=====
  markerGroup.value = new THREE.Group()
  earthGroup.value.add(markerGroup.value)

  // ===== 星空 =====
  createStarfield()

  // ===== 事件监听 =====
  window.addEventListener('resize', onWindowResize)
  renderer.value.domElement.addEventListener('click', onGlobeClick)
  renderer.value.domElement.addEventListener('mousemove', onGlobeHover)

  // ===== 启动 =====
  animate()
  updateMarkers()
  updateRegions()
  updateRoutes()

  loadingProgress.value = 100

  // 若入口带有定位参数，初始化后立即定位
  applyFocus()

  // 若入口指定了路线，自动选中并播放
  if (props.routeId) {
    const r = historyStore.routes.find((x) => x.id === Number(props.routeId))
    if (r) selectRoute(r, props.autoplay === '1' || props.autoplay === 'true')
  }
}

// ==================== 外部经纬度定位 ====================

let focusHoldUntil = 0
let focusRing: THREE.Sprite | null = null

/** 把地球旋转到指定经纬度朝向镜头，并放置定位环 */
function applyFocus() {
  const lat = props.focusLat == null ? NaN : Number(props.focusLat)
  const lng = props.focusLng == null ? NaN : Number(props.focusLng)
  if (Number.isNaN(lat) || Number.isNaN(lng) || !earthGroup.value) return

  // 计算该经纬度在地球本地坐标系的单位向量，旋转 Y 轴使其朝向 +Z（镜头方向）
  const p = latLngToVector3(lat, lng, 1)
  earthGroup.value.rotation.y = -Math.atan2(p.x, p.z)

  // 暂停自动自转 8 秒，避免定位点立刻漂走
  focusHoldUntil = performance.now() + 8000

  // 移除旧定位环
  if (focusRing && markerGroup.value) {
    markerGroup.value.remove(focusRing)
    disposeObject(focusRing)
    focusRing = null
  }

  // 新增定位环（脉冲光圈）
  if (markerGroup.value) {
    const canvas = document.createElement('canvas')
    canvas.width = 128
    canvas.height = 128
    const ctx = canvas.getContext('2d')!
    ctx.strokeStyle = 'rgba(120, 220, 255, 0.95)'
    ctx.lineWidth = 3
    ctx.beginPath()
    ctx.arc(64, 64, 40, 0, Math.PI * 2)
    ctx.stroke()
    ctx.strokeStyle = 'rgba(120, 220, 255, 0.35)'
    ctx.lineWidth = 8
    ctx.beginPath()
    ctx.arc(64, 64, 52, 0, Math.PI * 2)
    ctx.stroke()

    const tex = new THREE.CanvasTexture(canvas)
    const mat = new THREE.SpriteMaterial({
      map: tex,
      transparent: true,
      depthTest: true,
      depthWrite: false,
      blending: THREE.AdditiveBlending,
    })
    focusRing = new THREE.Sprite(mat)
    focusRing.scale.set(0.9, 0.9, 1)
    focusRing.position.copy(latLngToVector3(lat, lng, EARTH_RADIUS + 0.03))
    focusRing.userData.isFocusRing = true
    markerGroup.value.add(focusRing)
  }

  focusLabel.value = props.focusName ? `已定位：${props.focusName}` : '已定位到目标位置'
  window.setTimeout(() => {
    if (focusLabel.value.startsWith('已定位')) focusLabel.value = ''
  }, 5000)
}

/** 大气层光晕（正确的菲涅尔效果） */
function createAtmosphere(radius: number): THREE.Mesh {
  const geo = new THREE.SphereGeometry(radius * 1.18, 64, 64)

  // 在 view space 中计算菲涅尔（无需自定义 matrixWorld，Three.js 内置 modelViewMatrix + normalMatrix）
  const vert = `
    varying vec3 vNormal;
    varying vec3 vViewPos;
    void main() {
      vec4 mv = modelViewMatrix * vec4(position, 1.0);
      vViewPos = mv.xyz;
      vNormal = normalize(normalMatrix * normal);
      gl_Position = projectionMatrix * mv;
    }
  `

  const frag = `
    varying vec3 vNormal;
    varying vec3 vViewPos;
    uniform vec3 uGlowColor;
    uniform float uIntensity;
    void main() {
      // 视线方向：camera 在 view space 原点，指向 -Z
      vec3 viewDir = normalize(-vViewPos);
      float fresnel = pow(1.0 - abs(dot(viewDir, vNormal)), uIntensity);
      gl_FragColor = vec4(uGlowColor, 1.0) * fresnel;
    }
  `

  const mat = new THREE.ShaderMaterial({
    uniforms: {
      uGlowColor: { value: new THREE.Color(0x6aa8d8) },
      uIntensity: { value: 3.5 },
    },
    vertexShader: vert,
    fragmentShader: frag,
    blending: THREE.AdditiveBlending,
    side: THREE.BackSide,
    transparent: true,
    depthWrite: false,
  })

  return new THREE.Mesh(geo, mat)
}

/** 星空（直接加 scene，不跟随地球旋转） */
function createStarfield() {
  if (!scene.value) return
  const count = 4000
  const pos = new Float32Array(count * 3)
  for (let i = 0; i < count; i++) {
    const u = Math.random()
    const v = Math.random()
    const theta = 2 * Math.PI * u
    const phi = Math.acos(2 * v - 1)
    const r = 70 + Math.random() * 50
    pos[i * 3] = r * Math.sin(phi) * Math.cos(theta)
    pos[i * 3 + 1] = r * Math.sin(phi) * Math.sin(theta)
    pos[i * 3 + 2] = r * Math.cos(phi)
  }
  const geo = new THREE.BufferGeometry()
  geo.setAttribute('position', new THREE.BufferAttribute(pos, 3))
  const mat = new THREE.PointsMaterial({
    size: 0.35, sizeAttenuation: true,
    color: 0xffffff, transparent: true, opacity: 0.85,
    depthWrite: false,
  })
  scene.value.add(new THREE.Points(geo, mat))
}

/**
 * 为历史事件创建地理标记 —— 薄包装，内部调用 EarthGeography.createGeographicMarker
 * 所有经纬度转换逻辑集中在 EarthGeography 模块中
 */
function createEventMarker(event: HistoricalEvent): THREE.Group | null {
  const marker = createGeographicMarker(
    event.latitude!,
    event.longitude!,
    event,   // userData.data 上保存完整 event 对象
    { size: 0.055, color: 0xffcc33, emissive: 0xff9900 },
    EARTH_RADIUS,
  )
  return marker
}

function updateMarkers() {
  if (!markerGroup.value) return

  // 清理旧标记
  const children = [...markerGroup.value.children]
  for (const c of children) {
    markerGroup.value.remove(c)
    disposeObject(c)
  }

  // 创建新标记（所有 marker 都在 EarthGroup 本地坐标系下，自动跟随旋转）
  for (const event of historyStore.events) {
    const marker = createEventMarker(event)
    if (marker) markerGroup.value.add(marker)
  }
}

function disposeObject(obj: THREE.Object3D) {
  if (obj.geometry) obj.geometry.dispose()
  if (Array.isArray(obj.material)) {
    obj.material.forEach((m) => {
      m.dispose()
      if ((m as any).map) (m as any).map.dispose()
    })
  } else if ((obj as any).material) {
    const m = (obj as any).material as THREE.Material
    m.dispose()
    if ((m as any).map) (m as any).map.dispose()
  }
}

/**
 * 根据 store.historicalRegions 重建区域层
 * 年份切换时：先清理旧 region 所有子物体 → 释放 GPU 资源 → 重建
 * 地球旋转角度保持不变（因为只更新 regionLayer 子节点，不触发 EarthGroup reset）
 */
function updateRegions() {
  if (!regionLayer.value) return

  // 1. 清理旧的 region 所有子物体 + 释放资源
  const oldChildren = [...regionLayer.value.children]
  for (const child of oldChildren) {
    regionLayer.value.remove(child)
    disposeObject(child)
  }

  // 2. 为每个区域构建 MeshBundle 并添加
  for (const region of historyStore.historicalRegions) {
    if (!region.geometry) continue

    const bundles = buildRegionMeshes(
      region.geometry,
      {
        color: region.display_color || '#88aacc',
        opacity: region.display_opacity ?? 0.35,
        radius: EARTH_RADIUS,
        surfaceOffset: 0.03,  // 比 marker 稍高，但在 marker 之下
      },
    )

    // 用一个 sub-group 包起来，挂 region userData 方便 raycaster 定位
    const group = new THREE.Group()
    group.userData.region = region
    for (const bundle of bundles) {
      group.add(bundle.fill)
      group.add(bundle.border)
    }
    regionLayer.value.add(group)
  }

  console.log(`🌍 历史区域层重建：${historyStore.historicalRegions.length} 个区域`)
}

// ==================== 历史路线层 ====================

/** 数字标签 Sprite（节点序号） */
function makeStopLabel(text: string, color: string): THREE.Sprite {
  const canvas = document.createElement('canvas')
  canvas.width = 64
  canvas.height = 64
  const ctx = canvas.getContext('2d')!
  ctx.beginPath()
  ctx.arc(32, 32, 26, 0, Math.PI * 2)
  ctx.fillStyle = 'rgba(10, 14, 22, 0.85)'
  ctx.fill()
  ctx.strokeStyle = color
  ctx.lineWidth = 3
  ctx.stroke()
  ctx.fillStyle = '#ffffff'
  ctx.font = 'bold 28px sans-serif'
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  ctx.fillText(text, 32, 34)

  const tex = new THREE.CanvasTexture(canvas)
  tex.colorSpace = THREE.SRGBColorSpace
  const sprite = new THREE.Sprite(
    new THREE.SpriteMaterial({ map: tex, transparent: true, depthTest: true, depthWrite: false }),
  )
  sprite.scale.set(0.16, 0.16, 1)
  return sprite
}

/** 构建单条路线的 Three.js 对象 */
function buildRouteObject(route: HistoricalRoute): RouteObject | null {
  const stops = (route.stops || []).filter(
    (s) => s.latitude != null && s.longitude != null,
  )
  if (stops.length < 2) return null

  const path = buildRoutePath(
    stops.map((s) => ({
      latitude: s.latitude,
      longitude: s.longitude,
      segment_unknown: s.segment_unknown,
    })),
    EARTH_RADIUS,
    0.035,
  )
  if (path.points.length < 2) return null

  const colorHex = route.display_color || '#8b93a5'
  const group = new THREE.Group()
  group.userData.route = route

  const lines: RouteObject['lines'] = []
  const dashed = route.line_style === 'dashed' || route.evidence_level === 'illustrative'

  for (const leg of path.legs) {
    if (leg.count < 2) continue
    const geo = buildLineGeometry(path.points, leg.start, leg.count)

    const mat = dashed
      ? new THREE.LineDashedMaterial({
          color: colorHex,
          transparent: true,
          opacity: 0.85,
          dashSize: 0.05,
          gapSize: 0.035,
          depthTest: true,
          depthWrite: false,
        })
      : new THREE.LineBasicMaterial({
          color: colorHex,
          transparent: true,
          opacity: 0.9,
          depthTest: true,
          depthWrite: false,
        })

    const line = new THREE.Line(geo, mat)
    if (dashed) line.computeLineDistances()
    line.userData.routeId = route.id
    group.add(line)

    // 柔和发光（复用几何体，叠加渲染）
    const glowMat = new THREE.LineBasicMaterial({
      color: colorHex,
      transparent: true,
      opacity: 0.28,
      blending: THREE.AdditiveBlending,
      depthTest: true,
      depthWrite: false,
    })
    const glow = new THREE.Line(geo, glowMat)
    glow.userData.isGlow = true
    group.add(glow)

    lines.push({ line, glow, start: leg.start, count: leg.count })
  }

  // 节点
  const stopMeshes: THREE.Object3D[] = []
  stops.forEach((stop, i) => {
    if (stop.latitude == null || stop.longitude == null) return
    const pos = latLngToVector3(stop.latitude, stop.longitude, EARTH_RADIUS + 0.04)
    const radius = stop.is_pivot ? 0.032 : 0.02
    const mesh = new THREE.Mesh(
      new THREE.SphereGeometry(radius, 14, 14),
      new THREE.MeshStandardMaterial({
        color: colorHex,
        emissive: colorHex,
        emissiveIntensity: 0.45,
        roughness: 0.4,
        depthTest: true,
        depthWrite: true,
      }),
    )
    mesh.position.copy(pos)
    mesh.userData.stop = stop
    mesh.userData.routeId = route.id
    mesh.userData.placeId = stop.place_id
    group.add(mesh)
    stopMeshes.push(mesh)

    const label = makeStopLabel(String(stop.sequence), colorHex)
    label.position.copy(pos.clone().multiplyScalar(1.045))
    label.userData.isStopLabel = true
    label.scale.setScalar(stop.is_pivot ? 0.19 : 0.15)
    group.add(label)
  })

  return {
    route,
    group,
    lines,
    points: path.points,
    stopIndices: path.stopIndices,
    stopMeshes,
  }
}

/** 重建路线层（按当前年份过滤） */
function updateRoutes() {
  if (!routeLayer.value) return

  for (const child of [...routeLayer.value.children]) {
    routeLayer.value.remove(child)
    // 深入释放路线组内的线段、节点球、序号 Sprite 的 GPU 资源
    child.traverse?.((o) => disposeObject(o))
    disposeObject(child)
  }
  routeObjects = []
  // 游标可能挂在已销毁的路线组下，置空以便按需重建
  routeCursor = null

  // 当前年份有效路线 + 显式选中的路线（即使跨年也保留）
  const visible = [...historyStore.effectiveRoutes]
  if (selectedRoute.value && !visible.some((r) => r.id === selectedRoute.value!.id)) {
    visible.push(selectedRoute.value)
  }

  for (const route of visible) {
    const obj = buildRouteObject(route)
    if (!obj) continue
    routeObjects.push(obj)
    routeLayer.value.add(obj.group)
  }

  applyRouteHighlight()
  applyPlaybackProgress()
}

/** 高亮当前选中路线 */
function applyRouteHighlight() {
  const activeId = selectedRoute.value?.id ?? null
  for (const obj of routeObjects) {
    const isActive = obj.route.id === activeId
    for (const { line, glow } of obj.lines) {
      const lm = line.material as THREE.LineBasicMaterial
      lm.opacity = isActive ? 1 : 0.62
      const gm = glow.material as THREE.LineBasicMaterial
      gm.opacity = isActive ? 0.55 : 0.18
    }
    obj.stopMeshes.forEach((m) => {
      const mat = (m as THREE.Mesh).material as THREE.MeshStandardMaterial
      mat.emissiveIntensity = isActive ? 1.0 : 0.45
    })
  }
}

/** 根据播放进度更新线段显示范围与游标 */
function applyPlaybackProgress() {
  const activeId = selectedRoute.value?.id ?? null
  const obj = routeObjects.find((o) => o.route.id === activeId)
  if (!obj) {
    if (routeCursor) routeCursor.visible = false
    return
  }

  const total = obj.points.length
  const reveal = isPlaying.value || playProgress.value > 0
  const visibleCount = reveal ? Math.max(1, Math.round(playProgress.value * total)) : total

  for (const { line, glow, start, count } of obj.lines) {
    const local = Math.max(0, Math.min(count, visibleCount - start))
    if (reveal) {
      line.geometry.setDrawRange(0, local)
      glow.geometry.setDrawRange(0, local)
      line.visible = local > 1
      glow.visible = local > 1
    } else {
      line.geometry.setDrawRange(0, count)
      glow.geometry.setDrawRange(0, count)
      line.visible = true
      glow.visible = true
    }
  }

  // 游标
  if (!routeCursor && routeLayer.value) {
    routeCursor = new THREE.Mesh(
      new THREE.SphereGeometry(0.045, 16, 16),
      new THREE.MeshStandardMaterial({
        color: 0xffffff,
        emissive: 0x88ddff,
        emissiveIntensity: 1.4,
        depthTest: true,
      }),
    )
    routeCursor.renderOrder = 5
  }
  if (routeCursor) {
    const idx = Math.max(0, Math.min(total - 1, visibleCount - 1))
    routeCursor.position.copy(obj.points[idx])
    routeCursor.visible = reveal && playProgress.value < 1
    if (routeCursor.parent !== obj.group) {
      routeCursor.removeFromParent()
      obj.group.add(routeCursor)
    }
  }

  // 当前节点序号
  let idx = 0
  obj.stopIndices.forEach((pi, i) => {
    if (pi <= visibleCount - 1) idx = i
  })
  currentStopIdx.value = idx
}

/** 选择路线 */
function selectRoute(route: HistoricalRoute, autoPlay = false) {
  selectedRoute.value = route
  historyStore.setActiveRoute(route.id)
  playProgress.value = 0
  currentStopIdx.value = 0
  isPlaying.value = false
  // 确保该路线已构建（可能不在当前年份有效集合中）
  if (!routeObjects.some((o) => o.route.id === route.id)) {
    updateRoutes()
  } else {
    applyRouteHighlight()
    applyPlaybackProgress()
  }
  if (autoPlay) {
    setTimeout(() => togglePlay(), 150)
  }
}

function clearRoute() {
  selectedRoute.value = null
  historyStore.setActiveRoute(null)
  isPlaying.value = false
  playProgress.value = 0
  applyRouteHighlight()
  applyPlaybackProgress()
}

function togglePlay() {
  if (!selectedRoute.value) return
  if (playProgress.value >= 1) playProgress.value = 0
  isPlaying.value = !isPlaying.value
  applyPlaybackProgress()
}

function restartPlay() {
  playProgress.value = 0
  isPlaying.value = true
  applyPlaybackProgress()
}

function jumpStop(delta: number) {
  const obj = routeObjects.find((o) => o.route.id === selectedRoute.value?.id)
  if (!obj || obj.stopIndices.length === 0) return
  const target = Math.max(0, Math.min(obj.stopIndices.length - 1, currentStopIdx.value + delta))
  const total = obj.points.length
  playProgress.value = (obj.stopIndices[target] + 1) / total
  currentStopIdx.value = target
  isPlaying.value = false
  applyPlaybackProgress()
}

function setSpeed(s: number) {
  playSpeed.value = s
}

/** 当前播放到的节点名称 */
const currentStopName = computed(() => {
  const stops = selectedRoute.value?.stops
  if (!stops || stops.length === 0) return ''
  const idx = Math.max(0, Math.min(stops.length - 1, currentStopIdx.value))
  return stops[idx]?.name ?? ''
})

/** 拖动进度条：暂停并手动定位 */
function onSeek(e: Event) {
  const v = Number((e.target as HTMLInputElement).value)
  playProgress.value = Math.max(0, Math.min(1, v))
  isPlaying.value = false
  applyPlaybackProgress()
}

/** 切换播放速度 */
function onSpeedChange(e: Event) {
  const v = Number((e.target as HTMLSelectElement).value)
  if (!Number.isNaN(v) && v > 0) playSpeed.value = v
}

function onWindowResize() {
  if (!containerRef.value || !camera.value || !renderer.value) return
  const w = containerRef.value.clientWidth
  const h = containerRef.value.clientHeight
  camera.value.aspect = w / h
  camera.value.updateProjectionMatrix()
  renderer.value.setSize(w, h)
}

function onGlobeClick(e: MouseEvent) {
  if (!containerRef.value || !camera.value || !markerGroup.value) return

  const rect = containerRef.value.getBoundingClientRect()
  mouse.x = ((e.clientX - rect.left) / rect.width) * 2 - 1
  mouse.y = -((e.clientY - rect.top) / rect.height) * 2 + 1

  raycaster.setFromCamera(mouse, camera.value)

  // === 优先级：事件标记 > 历史区域 > 空白 ===

  // 1. 先检测事件标记核心球体（避免点到光晕 Sprite）
  const eventClickables: THREE.Object3D[] = []
  markerGroup.value.traverse((c) => {
    if ((c as THREE.Mesh).isMesh && (c.parent as THREE.Group)?.userData?.data) {
      eventClickables.push(c)
    }
  })
  const eventHits = raycaster.intersectObjects(eventClickables, false)

  if (eventHits.length > 0) {
    const group = eventHits[0].object.parent as THREE.Group
    const eventData = group.userData?.data as HistoricalEvent | undefined
    if (eventData?.id) {
      historyStore.selectEvent(eventData)
      return  // 命中事件标记，不再检测区域
    }
  }

  // 2. 路线节点（优先于路线本身）
  if (routeLayer.value) {
    const stopMeshes: THREE.Object3D[] = []
    routeLayer.value.traverse((c) => {
      if ((c as THREE.Mesh).isMesh && (c as any).userData?.stop) stopMeshes.push(c)
    })
    const stopHits = raycaster.intersectObjects(stopMeshes, false)
    if (stopHits.length > 0) {
      const data = stopHits[0].object.userData as { stop: RouteStop; routeId: number; placeId?: number }
      const route = historyStore.routes.find((r) => r.id === data.routeId)
      if (route) selectRoute(route)
      if (data.placeId) {
        router.push(`/place/${data.placeId}`)
      }
      return
    }
  }

  // 3. 路线本体（线段拾取）
  if (routeLayer.value) {
    const lines: THREE.Object3D[] = []
    routeLayer.value.traverse((c) => {
      if ((c as THREE.Line).isLine && !(c.userData as any)?.isGlow && (c.userData as any)?.routeId) {
        lines.push(c)
      }
    })
    raycaster.params.Line = { threshold: 0.055 }
    const lineHits = raycaster.intersectObjects(lines, false)
    if (lineHits.length > 0) {
      const routeId = (lineHits[0].object.userData as any).routeId as number
      const route = historyStore.routes.find((r) => r.id === routeId)
      if (route) {
        selectRoute(route)
        return
      }
    }
  }

  // 4. 再检测历史区域填充 Mesh
  if (regionLayer.value) {
    const regionFillMeshes: THREE.Object3D[] = []
    regionLayer.value.traverse((c) => {
      if (
        (c as THREE.Mesh).isMesh &&
        (c.parent as THREE.Group)?.userData?.region &&
        !((c.parent as THREE.Group).userData as any)._isBorder
      ) {
        regionFillMeshes.push(c)
      }
    })
    const regionHits = raycaster.intersectObjects(regionFillMeshes, false)
    if (regionHits.length > 0) {
      const group = regionHits[0].object.parent as THREE.Group
      const regionData = group.userData.region as HistoricalRegion | undefined
      if (regionData) {
        historyStore.selectRegion(regionData)
        return
      }
    }
  }

  // 3. 都没命中 → 清除所有选中
  historyStore.clearSelection()
  historyStore.clearRegionSelection()
}

// 悬停：显示 tooltip + 鼠标指针（事件标记优先，其次历史区域）
function onGlobeHover(e: MouseEvent) {
  if (!containerRef.value || !camera.value) return

  const rect = containerRef.value.getBoundingClientRect()
  mouse.x = ((e.clientX - rect.left) / rect.width) * 2 - 1
  mouse.y = -((e.clientY - rect.top) / rect.height) * 2 + 1
  raycaster.setFromCamera(mouse, camera.value)

  // 1. 先检测事件标记
  if (markerGroup.value) {
    const eventClickables: THREE.Object3D[] = []
    markerGroup.value.traverse((c) => {
      if ((c as THREE.Mesh).isMesh && (c.parent as THREE.Group)?.userData?.data) {
        eventClickables.push(c)
      }
    })
    const eventHits = raycaster.intersectObjects(eventClickables, false)
    if (eventHits.length > 0) {
      const group = eventHits[0].object.parent as THREE.Group
      const eventData = group.userData?.data as HistoricalEvent | undefined
      if (eventData) {
        document.body.style.cursor = 'pointer'
        hoveredMarker = group
        tooltipText.value = `${eventData.title} · ${eventData.year_display || formatYear(eventData.start_year, eventData.end_year)}`
        tooltipX.value = e.clientX - rect.left + 14
        tooltipY.value = e.clientY - rect.top - 10
        tooltipVisible.value = true
        return
      }
    }
  }

  // 2. 路线节点 / 路线本体
  if (routeLayer.value) {
    const stopMeshes: THREE.Object3D[] = []
    const routeLines: THREE.Object3D[] = []
    routeLayer.value.traverse((c) => {
      if ((c as THREE.Mesh).isMesh && (c as any).userData?.stop) stopMeshes.push(c)
      if ((c as THREE.Line).isLine && (c as any).userData?.routeId && !(c as any).userData?.isGlow) routeLines.push(c)
    })

    const stopHits = raycaster.intersectObjects(stopMeshes, false)
    if (stopHits.length > 0) {
      const d = stopHits[0].object.userData as { stop: RouteStop; routeId: number }
      document.body.style.cursor = 'pointer'
      hoveredMarker = null
      tooltipText.value = `${d.stop.sequence}. ${d.stop.name}${d.stop.place_id ? ' · 点击查看地点' : ''}`
      tooltipX.value = e.clientX - rect.left + 14
      tooltipY.value = e.clientY - rect.top - 10
      tooltipVisible.value = true
      return
    }

    raycaster.params.Line = { threshold: 0.055 }
    const lineHits = raycaster.intersectObjects(routeLines, false)
    if (lineHits.length > 0) {
      const routeId = (lineHits[0].object.userData as any).routeId as number
      const route = historyStore.routes.find((r) => r.id === routeId)
      if (route) {
        document.body.style.cursor = 'pointer'
        hoveredMarker = null
        tooltipText.value = `${route.name} · ${route.route_type_label} · 点击选择路线`
        tooltipX.value = e.clientX - rect.left + 14
        tooltipY.value = e.clientY - rect.top - 10
        tooltipVisible.value = true
        return
      }
    }
  }

  // 3. 再检测历史区域
  if (regionLayer.value) {
    const regionFills: THREE.Object3D[] = []
    regionLayer.value.traverse((c) => {
      if (
        (c as THREE.Mesh).isMesh &&
        (c.parent as THREE.Group)?.userData?.region &&
        !((c.parent as THREE.Group).userData as any)._isBorder
      ) {
        regionFills.push(c)
      }
    })
    const regionHits = raycaster.intersectObjects(regionFills, false)
    if (regionHits.length > 0) {
      const group = regionHits[0].object.parent as THREE.Group
      const regionData = group.userData.region as HistoricalRegion | undefined
      if (regionData) {
        document.body.style.cursor = 'pointer'
        hoveredMarker = null
        const typeLabel = typeLabelMap[regionData.region_type] || regionData.region_type
        tooltipText.value = `${regionData.name} · ${typeLabel}`
        tooltipX.value = e.clientX - rect.left + 14
        tooltipY.value = e.clientY - rect.top - 10
        tooltipVisible.value = true
        return
      }
    }
  }

  // 没 hover 到任何可交互对象 → 隐藏 tooltip
  document.body.style.cursor = 'default'
  if (hoveredMarker) hoveredMarker = null
  tooltipVisible.value = false
}

const typeLabelMap: Record<string, string> = {
  political_territory: '政权疆域',
  cultural_influence: '文明影响',
  activity_area: '活动区域',
  disputed_area: '争议区域',
}

/**
 * 动画循环 —— 核心修复
 * EarthGroup 统一旋转 → 地球、云层、标记一起转
 * 云层额外差速旋转
 * OrbitControls 让用户鼠标操作，自动恢复时 EarthGroup 继续自转
 */
function animate() {
  animationId = requestAnimationFrame(animate)
  const dt = clock.getDelta()
  const t = clock.elapsedTime

  // ===== EarthGroup 统一控制地球自转 =====
  // 检查用户是否在拖拽（OrbitControls），拖拽时暂停自转
  // OrbitControls.isDragging 是内部属性
  const isUserInteracting = controls.value?.isDragging ?? false
  const isFocusHolding = performance.now() < focusHoldUntil

  if (!isUserInteracting && !isFocusHolding && earthGroup.value) {
    earthGroup.value.rotation.y += dt * 0.03 // 约 2.7 分钟转一圈，自然缓慢
  }

  // 主光源跟随相机，保证朝向观众的一面始终被照亮
  if (sunLightRef.value && camera.value) {
    const dir = camera.value.position.clone().normalize()
    sunLightRef.value.position.set(dir.x * 10 + 2, dir.y * 10 + 1.5, dir.z * 10)
  }

  // 定位环脉冲
  if (focusRing) {
    const s = 0.9 + Math.sin(t * 3) * 0.18
    focusRing.scale.set(s, s, 1)
    ;(focusRing.material as THREE.SpriteMaterial).opacity = 0.65 + Math.sin(t * 3) * 0.3
  }

  // ===== 云层差速旋转（在 EarthGroup 内部，额外叠加）=====
  if (clouds.value && earthGroup.value) {
    clouds.value.rotation.y += dt * 0.008
  }

  // ===== 标记脉冲动画（选中状态放大脉冲）=====
  if (markerGroup.value) {
    for (const marker of markerGroup.value.children) {
      const sphere = marker.userData.sphere as THREE.Mesh | undefined
      const glow = marker.userData.glow as THREE.Sprite | undefined
      const ring = marker.userData.ring as THREE.Sprite | undefined
      const isSelected = marker.userData.selected === true

      // 选中时基础尺寸 + 脉冲幅度都更大
      const baseScale = isSelected ? 1.0 : 1.0
      const pulseAmp = isSelected ? 0.4 : 0.15

      if (sphere) {
        const s = baseScale + Math.sin(t * (isSelected ? 4 : 3) + marker.position.x) * pulseAmp
        sphere.scale.setScalar(s)
      }
      if (glow) {
        const baseS = isSelected ? 1.1 : 0.7
        const amp = isSelected ? 0.25 : 0.15
        const s = baseS + Math.sin(t * (isSelected ? 2.5 : 1.5) + marker.position.z * 0.5) * amp
        glow.scale.set(s, s, 1)
        const baseO = isSelected ? 1.0 : 0.75
        ;(glow.material as THREE.SpriteMaterial).opacity =
          baseO + Math.sin(t * (isSelected ? 3 : 2) + marker.position.y) * (isSelected ? 0.2 : 0.15)
      }
      if (ring) {
        const r = 0.3 + (Math.sin(t * (isSelected ? 5 : 4) + marker.position.x) * 0.5 + 0.5) * (isSelected ? 0.5 : 0.3)
        ring.scale.set(r, r, 1)
        ;(ring.material as THREE.SpriteMaterial).opacity = Math.max(0, 0.6 - r * 0.8)
      }
    }
  }

  // ===== 路线播放推进（只更新必要属性，不重建几何体）=====
  if (isPlaying.value && selectedRoute.value) {
    playProgress.value = Math.min(1, playProgress.value + dt * 0.12 * playSpeed.value)
    applyPlaybackProgress()
    if (playProgress.value >= 1) {
      isPlaying.value = false
      applyPlaybackProgress()
    }
  }

  controls.value?.update()
  renderer.value?.render(scene.value!, camera.value!)
}

function cleanup() {
  cancelAnimationFrame(animationId)
  window.removeEventListener('resize', onWindowResize)
  if (renderer.value) {
    renderer.value.domElement.removeEventListener('click', onGlobeClick)
    renderer.value.domElement.removeEventListener('mousemove', onGlobeHover)
  }
  scene.value?.traverse((obj) => {
    disposeObject(obj)
    ;(obj as any).geometry?.dispose?.()
  })
  if (renderer.value && containerRef.value) {
    containerRef.value.removeChild(renderer.value.domElement)
    renderer.value.dispose()
  }
}

// ===== 生命周期 =====
watch(() => historyStore.events, () => updateMarkers(), { deep: false })
watch(() => historyStore.historicalRegions, () => updateRegions(), { deep: false })
watch(
  () => historyStore.effectiveRoutes,
  () => updateRoutes(),
  { deep: false },
)
// 年份切换后路线集合变化，重新渲染（保持地球旋转与缩放不变）
// 说明：effectiveRoutes 依赖 currentYear，已能覆盖年份变化，无需重复监听 currentYear

// 外部定位参数变化（同一页面内再次点击「在地球上定位」）
watch(
  () => [props.focusLat, props.focusLng, props.focusName],
  () => applyFocus(),
)

// 外部指定路线
watch(
  () => [props.routeId, props.autoplay],
  () => {
    if (!props.routeId) return
    const r = historyStore.routes.find((x) => x.id === Number(props.routeId))
    if (r) selectRoute(r, props.autoplay === '1' || props.autoplay === 'true')
  },
)

// 路线数据异步加载完成后，若入口指定了路线则补选中
watch(
  () => historyStore.routes,
  () => {
    if (!props.routeId || selectedRoute.value) return
    const r = historyStore.routes.find((x) => x.id === Number(props.routeId))
    if (r) selectRoute(r, props.autoplay === '1' || props.autoplay === 'true')
  },
  { deep: false },
)

/**
 * 监听 store.selectedEvent → 对应 marker 高亮
 * 选中时：发光加强 + 放大 + 颜色改为白金
 * 取消选中时：恢复默认样式
 */
watch(
  () => historyStore.selectedEvent,
  (selected, prev) => {
    if (!markerGroup.value) return

    // 先恢复所有 marker 默认样式
    for (const marker of markerGroup.value.children) {
      const sphere = marker.userData.sphere as THREE.Mesh | undefined
      if (sphere) {
        const mat = sphere.material as THREE.MeshStandardMaterial
        mat.emissiveIntensity = 0.4
        ;(mat.color as THREE.Color).setHex(0xffcc33)
        ;(mat.emissive as THREE.Color).setHex(0xff9900)
        marker.scale.setScalar(1)
      }
      marker.userData.selected = false
    }

    // 再高亮选中的那个
    if (selected) {
      const selectedId = selected.id
      for (const marker of markerGroup.value.children) {
        const eventData = marker.userData.data as HistoricalEvent | undefined
        if (eventData?.id === selectedId) {
          const sphere = marker.userData.sphere as THREE.Mesh | undefined
          if (sphere) {
            const mat = sphere.material as THREE.MeshStandardMaterial
            mat.emissiveIntensity = 1.2
            ;(mat.color as THREE.Color).setHex(0xffffff)
            ;(mat.emissive as THREE.Color).setHex(0xffdd55)
            // 脉冲动画会用 scale 覆盖，这里标记 selected 让 animate() 也同步处理
          }
          marker.userData.selected = true
          break
        }
      }
    }
  },
)

onMounted(() => {
  setTimeout(() => {
    initScene().catch((err) => {
      console.error('Three.js 初始化失败:', err)
      loadError.value = '场景初始化失败'
    })
  }, 50)
})

onUnmounted(() => cleanup())
</script>

<template>
  <div ref="containerRef" class="globe-wrapper">
    <!-- 纹理加载进度 -->
    <div v-if="loadingProgress < 100 && !loadError" class="loading-overlay">
      <div class="loading-content">
        <el-icon class="is-loading" :size="20"><Loading /></el-icon>
        <span>加载地球纹理 {{ loadingProgress }}%</span>
        <div class="progress-bar">
          <div class="progress-fill" :style="{ width: loadingProgress + '%' }"></div>
        </div>
      </div>
    </div>

    <!-- 错误提示 -->
    <div v-if="loadError" class="error-overlay">
      <el-icon :size="28" color="#c85a54"><Warning /></el-icon>
      <p>{{ loadError }}</p>
    </div>

    <!-- 定位提示 -->
    <Transition name="fade">
      <div v-if="focusLabel" class="focus-badge">
        <span class="focus-dot"></span>{{ focusLabel }}
      </div>
    </Transition>

    <!-- ============ HTML Tooltip（overlay 层，不进入 Three.js 场景）============ -->
    <Transition name="fade">
      <div
        v-if="tooltipVisible"
        class="marker-tooltip"
        :style="{ transform: `translate(${tooltipX}px, ${tooltipY}px)` }"
      >
        {{ tooltipText }}
      </div>
    </Transition>

    <!-- ============ 选中事件/区域信息面板 ============ -->
    <!-- 一次只显示一个：选中事件时不显示区域，选中区域时不显示事件 -->
    <Transition name="slide-right">
      <div v-if="historyStore.selectedEvent && !historyStore.selectedRegion" class="selected-event-card">
        <button class="card-close" @click="historyStore.clearSelection()">
          <el-icon><Close /></el-icon>
        </button>
        <div class="card-content">
          <div class="card-title">{{ historyStore.selectedEvent.title }}</div>
          <div class="card-year">{{ historyStore.selectedEvent.year_display || formatYear(historyStore.selectedEvent.start_year, historyStore.selectedEvent.end_year) }}</div>
          <div v-if="historyStore.selectedEvent.location" class="card-location">
            <el-icon><Location /></el-icon>
            {{ historyStore.selectedEvent.location }}
          </div>
          <div v-if="historyStore.selectedEvent.summary" class="card-summary">
            {{ historyStore.selectedEvent.summary }}
          </div>
          <button class="card-detail-btn" @click="router.push('/event/' + historyStore.selectedEvent!.id)">
            查看详情 →
          </button>
        </div>
      </div>
    </Transition>

    <!-- 选中历史区域面板 -->
    <Transition name="slide-right">
      <div v-if="historyStore.selectedRegion" class="selected-event-card">
        <button class="card-close" @click="historyStore.clearRegionSelection()">
          <el-icon><Close /></el-icon>
        </button>
        <div class="card-content">
          <div class="card-title">{{ historyStore.selectedRegion.name }}</div>
          <div class="card-year">
            {{ typeLabelMap[historyStore.selectedRegion.region_type] || historyStore.selectedRegion.region_type }}
            · {{ formatYear(historyStore.selectedRegion.start_year, historyStore.selectedRegion.end_year) }}
          </div>
          <div v-if="historyStore.selectedRegion.civilization?.name" class="card-location">
            <el-icon><Globe /></el-icon>
            所属文明：{{ historyStore.selectedRegion.civilization.name }}
          </div>
          <div v-if="historyStore.selectedRegion.control_status !== 'controlled'" class="card-tags">
            <span class="tag">{{ { controlled:'明确控制', claimed:'声称拥有', influenced:'影响区域', disputed:'存在争议', approximate:'近似范围' }[historyStore.selectedRegion.control_status] || historyStore.selectedRegion.control_status }}</span>
            <span class="tag tag-soft">边界{{ historyStore.selectedRegion.confidence_level === 'approximate' ? '为近似范围' : '可信度'+historyStore.selectedRegion.confidence_level }}</span>
          </div>
          <div v-if="historyStore.selectedRegion.notes" class="card-summary">
            <span class="notes-label">区域说明：</span>{{ historyStore.selectedRegion.notes }}
          </div>
          <div v-if="historyStore.selectedRegion.source_reference" class="card-source">
            来源：{{ historyStore.selectedRegion.source_reference }}
          </div>
        </div>
      </div>
    </Transition>
    <!-- ============ 历史路线面板 ============ -->
    <div class="route-panel-wrap">
      <button
        class="route-toggle"
        :class="{ active: routePanelOpen }"
        @click="routePanelOpen = !routePanelOpen"
      >
        历史路线
        <span class="rt-count">{{ historyStore.routes.length }}</span>
      </button>

      <Transition name="fade">
        <div v-if="routePanelOpen" class="route-panel">
          <div class="rp-head">
            按当前年份高亮
            <span class="rp-year">{{ historyStore.currentYearDisplay }}</span>
          </div>
          <div v-if="!historyStore.routes.length" class="rp-empty">暂无路线数据</div>
          <ul class="rp-list">
            <li
              v-for="r in historyStore.routes"
              :key="r.id"
              class="rp-item"
              :class="{
                active: selectedRoute?.id === r.id,
                dim: !historyStore.effectiveRoutes.some((x) => x.id === r.id),
              }"
              @click="selectRoute(r)"
            >
              <span class="rp-dot" :style="{ background: r.display_color }"></span>
              <span class="rp-main">
                <span class="rp-name">{{ r.name }}</span>
                <span class="rp-meta">{{ r.route_type_label }} · {{ routeYearText(r) }}</span>
              </span>
              <span
                v-if="!historyStore.effectiveRoutes.some((x) => x.id === r.id)"
                class="rp-out"
              >非当前时期</span>
            </li>
          </ul>
        </div>
      </Transition>
    </div>

    <!-- ============ 选中路线卡片 ============ -->
    <Transition name="slide-right">
      <div
        v-if="selectedRoute && !historyStore.selectedEvent && !historyStore.selectedRegion"
        class="selected-event-card route-card"
      >
        <button class="card-close" @click="clearRoute()">
          <el-icon><Close /></el-icon>
        </button>
        <div class="card-content">
          <div class="route-type-line">
            <span class="route-type-dot" :style="{ background: selectedRoute.display_color }"></span>
            {{ selectedRoute.route_type_label }}
          </div>
          <div class="card-title">{{ selectedRoute.name }}</div>
          <div class="card-year">{{ routeYearText(selectedRoute) }}</div>
          <div class="card-tags">
            <span class="tag">{{ selectedRoute.evidence_label }}</span>
            <span class="tag tag-soft">可信度：{{ selectedRoute.confidence_label }}</span>
          </div>
          <div v-if="selectedRoute.description" class="card-summary">
            {{ selectedRoute.description }}
          </div>
          <div class="route-stop-line">
            {{ (selectedRoute.stops || []).length }} 个节点
            <template v-if="currentStopName"> · 当前：{{ currentStopName }}</template>
          </div>
          <button class="card-detail-btn" @click="router.push('/route/' + selectedRoute.id)">
            查看路线详情 →
          </button>
        </div>
      </div>
    </Transition>

    <!-- ============ 路线播放控制条 ============ -->
    <Transition name="fade">
      <div v-if="selectedRoute" class="route-player">
        <button class="rp-btn" title="上一节点" @click="jumpStop(-1)">‹</button>
        <button class="rp-btn play" :title="isPlaying ? '暂停' : '播放'" @click="togglePlay">
          {{ isPlaying ? '❚❚' : '▶' }}
        </button>
        <button class="rp-btn" title="下一节点" @click="jumpStop(1)">›</button>
        <button class="rp-btn" title="重新播放" @click="restartPlay">↺</button>
        <input
          class="rp-range"
          type="range"
          min="0"
          max="1"
          step="0.001"
          :value="playProgress"
          @input="onSeek"
        />
        <span class="rp-progress">{{ Math.round(playProgress * 100) }}%</span>
        <select class="rp-speed" :value="playSpeed" @change="onSpeedChange">
          <option :value="0.5">0.5x</option>
          <option :value="1">1x</option>
          <option :value="2">2x</option>
          <option :value="4">4x</option>
        </select>
      </div>
    </Transition>
  </div>
</template>

<style scoped>
.globe-wrapper {
  width: 100%;
  height: 100%;
  position: relative;
  background: radial-gradient(ellipse at center, #0b1426 0%, #03060c 80%, #000 100%);
  overflow: hidden;
}

.loading-overlay, .error-overlay {
  position: absolute;
  top: 16px;
  left: 50%;
  transform: translateX(-50%);
  z-index: 10;
}

.loading-overlay {
  padding: 10px 18px;
  background: rgba(0, 0, 0, 0.75);
  backdrop-filter: blur(10px);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 10px;
  color: var(--text-secondary);
  font-size: 13px;
  min-width: 180px;
  text-align: center;
}

.loading-content {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
}

.progress-bar {
  width: 100%;
  height: 3px;
  background: rgba(255, 255, 255, 0.12);
  border-radius: 2px;
  overflow: hidden;
}

.progress-fill {
  height: 100%;
  background: linear-gradient(90deg, #d4a853, #ffcc33);
  transition: width 0.25s ease;
}

.error-overlay {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  padding: 14px 22px;
  background: rgba(200, 90, 84, 0.15);
  border: 1px solid #c85a54;
  border-radius: 10px;
  color: #ffaaa5;
  font-size: 13px;
}

/* ============ 定位提示 ============ */
.focus-badge {
  position: absolute;
  bottom: 16px;
  left: 50%;
  transform: translateX(-50%);
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 7px 16px;
  background: rgba(10, 24, 38, 0.88);
  border: 1px solid rgba(120, 220, 255, 0.4);
  border-radius: 20px;
  color: #9fe0ff;
  font-size: 13px;
  z-index: 12;
  backdrop-filter: blur(8px);
  box-shadow: 0 0 24px rgba(120, 220, 255, 0.15);
}

.focus-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #78dcff;
  box-shadow: 0 0 10px #78dcff;
  animation: focusPulse 1.4s infinite ease-in-out;
}

@keyframes focusPulse {
  0%, 100% { opacity: 0.5; transform: scale(0.85); }
  50% { opacity: 1; transform: scale(1.15); }
}

/* ============ Tooltip ============ */
.marker-tooltip {
  position: absolute;
  top: 0;
  left: 0;
  background: rgba(0, 0, 0, 0.88);
  backdrop-filter: blur(8px);
  border: 1px solid rgba(255, 204, 51, 0.4);
  border-radius: 8px;
  padding: 8px 14px;
  color: #ffe68a;
  font-size: 13px;
  font-weight: 500;
  white-space: nowrap;
  pointer-events: none;
  z-index: 20;
  box-shadow: 0 4px 16px rgba(0, 0, 0, 0.4), 0 0 20px rgba(255, 204, 51, 0.15);
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.15s ease;
}
.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

/* ============ 选中事件面板 ============ */
.selected-event-card {
  position: absolute;
  top: 16px;
  right: 16px;
  width: 280px;
  background: rgba(14, 20, 36, 0.92);
  backdrop-filter: blur(12px);
  border: 1px solid rgba(255, 204, 51, 0.3);
  border-radius: 12px;
  padding: 16px 20px;
  z-index: 15;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.5), 0 0 24px rgba(255, 204, 51, 0.1);
}

.card-close {
  position: absolute;
  top: 8px;
  right: 8px;
  background: transparent;
  border: none;
  color: var(--text-muted);
  cursor: pointer;
  padding: 4px;
  border-radius: 4px;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: all 0.15s;
}
.card-close:hover {
  background: rgba(255, 255, 255, 0.1);
  color: var(--text-primary);
}

.card-title {
  font-size: 16px;
  font-weight: 600;
  color: var(--text-primary);
  margin-bottom: 4px;
  padding-right: 24px;
}

.card-year {
  font-size: 12px;
  color: var(--accent-primary);
  font-weight: 500;
  margin-bottom: 8px;
}

.card-location {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: 12px;
  color: var(--accent-secondary);
  margin-bottom: 8px;
}

.card-summary {
  font-size: 13px;
  color: var(--text-secondary);
  line-height: 1.6;
  margin-bottom: 12px;
  max-height: 100px;
  overflow-y: auto;
}

.card-detail-btn {
  width: 100%;
  padding: 8px;
  background: linear-gradient(135deg, var(--accent-primary), var(--accent-secondary));
  border: none;
  border-radius: 6px;
  color: var(--bg-primary);
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.15s;
}
.card-detail-btn:hover {
  transform: translateY(-1px);
  box-shadow: 0 4px 12px rgba(212, 168, 83, 0.3);
}

.card-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-bottom: 10px;
}

.tag {
  display: inline-block;
  padding: 2px 10px;
  font-size: 11px;
  border-radius: 10px;
  background: rgba(212, 168, 83, 0.15);
  color: var(--accent-primary);
  border: 1px solid rgba(212, 168, 83, 0.3);
}

.tag-soft {
  background: rgba(255, 255, 255, 0.06);
  color: var(--text-muted);
  border-color: rgba(255, 255, 255, 0.1);
}

.card-source {
  font-size: 11px;
  color: var(--text-muted);
  border-top: 1px solid rgba(255, 255, 255, 0.08);
  padding-top: 8px;
  margin-top: 4px;
}

.notes-label {
  color: var(--text-muted);
  font-size: 12px;
}

.slide-right-enter-active,
.slide-right-leave-active {
  transition: all 0.2s ease;
}
.slide-right-enter-from,
.slide-right-leave-to {
  opacity: 0;
  transform: translateX(20px);
}

/* ============ 历史路线面板 ============ */
.route-panel-wrap {
  position: absolute;
  bottom: 56px;
  left: 16px;
  z-index: 16;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
}

.route-toggle {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 7px 14px;
  background: rgba(14, 20, 36, 0.9);
  backdrop-filter: blur(10px);
  border: 1px solid rgba(212, 168, 83, 0.35);
  border-radius: 20px;
  color: var(--accent-primary);
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.15s;
}
.route-toggle:hover,
.route-toggle.active {
  background: rgba(212, 168, 83, 0.18);
  box-shadow: 0 0 18px rgba(212, 168, 83, 0.18);
}
.rt-count {
  font-size: 11px;
  padding: 0 7px;
  border-radius: 9px;
  background: rgba(212, 168, 83, 0.25);
  color: var(--accent-primary);
}

.route-panel {
  width: 280px;
  max-height: 320px;
  overflow-y: auto;
  background: rgba(14, 20, 36, 0.94);
  backdrop-filter: blur(12px);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 12px;
  padding: 12px;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.5);
}

.rp-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  font-size: 11px;
  color: var(--text-muted);
  margin-bottom: 8px;
  padding: 0 2px;
}
.rp-year {
  color: var(--accent-secondary);
  font-weight: 600;
}
.rp-empty {
  font-size: 12px;
  color: var(--text-muted);
  text-align: center;
  padding: 12px 0;
}

.rp-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.rp-item {
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 8px 9px;
  border-radius: 8px;
  cursor: pointer;
  border: 1px solid transparent;
  transition: all 0.15s;
}
.rp-item:hover {
  background: rgba(255, 255, 255, 0.06);
}
.rp-item.active {
  background: rgba(212, 168, 83, 0.14);
  border-color: rgba(212, 168, 83, 0.35);
}
.rp-item.dim {
  opacity: 0.5;
}
.rp-dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  flex-shrink: 0;
  box-shadow: 0 0 8px currentColor;
}
.rp-main {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}
.rp-name {
  font-size: 13px;
  color: var(--text-primary);
  font-weight: 500;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.rp-meta {
  font-size: 11px;
  color: var(--text-muted);
}
.rp-out {
  margin-left: auto;
  font-size: 10px;
  color: var(--text-muted);
  border: 1px solid rgba(255, 255, 255, 0.12);
  border-radius: 8px;
  padding: 1px 6px;
  flex-shrink: 0;
}

/* ============ 选中路线卡片补充 ============ */
.route-card {
  border-color: rgba(212, 168, 83, 0.3);
}
.route-type-line {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  color: var(--accent-secondary);
  margin-bottom: 6px;
}
.route-type-dot {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  box-shadow: 0 0 8px currentColor;
}
.route-stop-line {
  font-size: 12px;
  color: var(--text-muted);
  margin-bottom: 12px;
}

/* ============ 路线播放控制条 ============ */
.route-player {
  position: absolute;
  bottom: 14px;
  left: 50%;
  transform: translateX(-50%);
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 8px 14px;
  background: rgba(10, 16, 30, 0.92);
  backdrop-filter: blur(12px);
  border: 1px solid rgba(212, 168, 83, 0.3);
  border-radius: 24px;
  z-index: 18;
  box-shadow: 0 8px 28px rgba(0, 0, 0, 0.5);
}
.rp-btn {
  width: 30px;
  height: 30px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(255, 255, 255, 0.07);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 50%;
  color: var(--text-secondary);
  font-size: 13px;
  cursor: pointer;
  transition: all 0.15s;
}
.rp-btn:hover {
  background: rgba(212, 168, 83, 0.2);
  color: var(--accent-primary);
}
.rp-btn.play {
  background: linear-gradient(135deg, var(--accent-primary), var(--accent-secondary));
  color: var(--bg-primary);
  font-size: 12px;
  border: none;
}
.rp-range {
  width: 160px;
  accent-color: var(--accent-primary);
  cursor: pointer;
}
.rp-progress {
  font-size: 11px;
  color: var(--text-muted);
  min-width: 34px;
  text-align: right;
}
.rp-speed {
  background: rgba(255, 255, 255, 0.07);
  border: 1px solid rgba(255, 255, 255, 0.12);
  border-radius: 6px;
  color: var(--text-secondary);
  font-size: 12px;
  padding: 3px 6px;
  cursor: pointer;
}
</style>
