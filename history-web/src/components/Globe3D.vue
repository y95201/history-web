<script setup lang="ts">
import { ref, onMounted, onUnmounted, watch, shallowRef } from 'vue'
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
} from '@/utils/EarthGeography'
import { formatYear } from '@/api/history'
import type { HistoricalRegion } from '@/api/history'

const historyStore = useHistoryStore()
const router = useRouter()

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
const renderer = shallowRef<THREE.WebGLRenderer>()
const controls = shallowRef<OrbitControls>()

// ===== 统一地球组 =====
// EarthGroup 挂载所有地球相关对象，统一控制旋转
const earthGroup = shallowRef<THREE.Group>()
const globe = shallowRef<THREE.Mesh>()
const clouds = shallowRef<THREE.Mesh>()
const atmosphere = shallowRef<THREE.Mesh>()
const regionLayer = shallowRef<THREE.Group>()  // 历史区域层（在 Globe 之上、Markers 之下）
const markerGroup = shallowRef<THREE.Group>()

const raycaster = new THREE.Raycaster()
const mouse = new THREE.Vector2()
const clock = new THREE.Clock()

let animationId = 0
let texturesLoaded = 0
const TOTAL_TEXTURES = 4

// ============ 纹理资源（Three.js 官方示例，公开授权）============
const TEXTURE_URLS = {
  earthMap: 'https://threejs.org/examples/textures/planets/earth_atmos_2048.jpg',
  earthNormal: 'https://threejs.org/examples/textures/planets/earth_normal_2048.jpg',
  clouds: 'https://threejs.org/examples/textures/planets/earth_clouds_1024.png',
  specular: 'https://threejs.org/examples/textures/planets/earth_specular_2048.jpg',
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

  // 半球光：天蓝色 + 地面暖色，替代纯 Ambient 让背光面有自然色调
  const hemiLight = new THREE.HemisphereLight(0x88bbff, 0x334422, 0.55)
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

  loadingProgress.value = 100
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

  // 2. 再检测历史区域填充 Mesh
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

  // 2. 再检测历史区域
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

  if (!isUserInteracting && earthGroup.value) {
    earthGroup.value.rotation.y += dt * 0.03 // 约 2.7 分钟转一圈，自然缓慢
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
</style>
