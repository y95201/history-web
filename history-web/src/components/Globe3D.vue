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
} from '@/utils/EarthGeography'

const historyStore = useHistoryStore()
const router = useRouter()

const containerRef = ref<HTMLDivElement | null>(null)
const loadingProgress = ref(0)
const loadError = ref<string | null>(null)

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

  // 只对核心球体 Mesh 做射线拾取（避免点到光晕 Sprite）
  const clickables: THREE.Object3D[] = []
  markerGroup.value.traverse((c) => {
    // EarthGeography 的 sphere 是 Mesh（球体几何体），可点击
    if ((c as THREE.Mesh).isMesh && (c.parent as THREE.Group)?.userData?.data) {
      clickables.push(c)
    }
  })
  const intersects = raycaster.intersectObjects(clickables, false)

  if (intersects.length > 0) {
    const group = intersects[0].object.parent as THREE.Group
    const eventData = group.userData?.data as HistoricalEvent | undefined
    if (eventData?.id) {
      console.log('🌍 点击地理标记:', eventData.title,
        `(lat=${group.userData.latitude}, lng=${group.userData.longitude})`)
      router.push(`/event/${eventData.id}`)
    }
  }
}

// 悬停高亮（后续可扩展 tooltip）
function onGlobeHover(e: MouseEvent) {
  if (!containerRef.value || !camera.value || !markerGroup.value) return
  const rect = containerRef.value.getBoundingClientRect()
  mouse.x = ((e.clientX - rect.left) / rect.width) * 2 - 1
  mouse.y = -((e.clientY - rect.top) / rect.height) * 2 + 1
  raycaster.setFromCamera(mouse, camera.value)

  const allMarkers: THREE.Object3D[] = []
  markerGroup.value.traverse((c) => allMarkers.push(c))
  const intersects = raycaster.intersectObjects(allMarkers, false)

  document.body.style.cursor = intersects.length > 0 ? 'pointer' : 'default'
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

  // ===== 标记脉冲动画（标记不旋转，它在 EarthGroup 本地坐标系里，跟着 EarthGroup 一起转）=====
  if (markerGroup.value) {
    for (const marker of markerGroup.value.children) {
      const sphere = marker.userData.sphere as THREE.Mesh | undefined
      const glow = marker.userData.glow as THREE.Sprite | undefined
      const ring = marker.userData.ring as THREE.Sprite | undefined

      // 核心小球脉冲
      if (sphere) {
        const s = 1 + Math.sin(t * 3 + marker.position.x) * 0.15
        sphere.scale.setScalar(s)
      }
      // 外光晕缓慢缩放
      if (glow) {
        const s = 0.7 + Math.sin(t * 1.5 + marker.position.z * 0.5) * 0.15
        glow.scale.set(s, s, 1)
        ;(glow.material as THREE.SpriteMaterial).opacity = 0.75 + Math.sin(t * 2 + marker.position.y) * 0.15
      }
      // 内圈脉冲
      if (ring) {
        const s = 0.3 + (Math.sin(t * 4 + marker.position.x) * 0.5 + 0.5) * 0.3
        ring.scale.set(s, s, 1)
        ;(ring.material as THREE.SpriteMaterial).opacity = 0.6 - s * 0.8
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
    <div v-if="loadingProgress < 100 && !loadError" class="loading-overlay">
      <div class="loading-content">
        <el-icon class="is-loading" :size="20"><Loading /></el-icon>
        <span>加载地球纹理 {{ loadingProgress }}%</span>
        <div class="progress-bar">
          <div class="progress-fill" :style="{ width: loadingProgress + '%' }"></div>
        </div>
      </div>
    </div>

    <div v-if="loadError" class="error-overlay">
      <el-icon :size="28" color="#c85a54"><Warning /></el-icon>
      <p>{{ loadError }}</p>
    </div>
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
</style>
