<script setup lang="ts">
import { useRoute, useRouter } from 'vue-router'
import { ref, onMounted, onUnmounted, shallowRef } from 'vue'
import * as THREE from 'three'
import { ArrowLeft, Loading } from '@element-plus/icons-vue'

const route = useRoute()
const router = useRouter()
const containerRef = ref<HTMLDivElement | null>(null)

const scene = shallowRef<THREE.Scene>()
const camera = shallowRef<THREE.PerspectiveCamera>()
const renderer = shallowRef<THREE.WebGLRenderer>()
let animationId = 0

const loading = ref(true)
const loadProgress = ref(0)

function goBack() {
  if (confirm('退出历史场景？')) {
    router.push('/')
  }
}

/** Phase 5 示例场景：古代建筑场景 */
function createDemoScene() {
  if (!containerRef.value) return

  const width = containerRef.value.clientWidth
  const height = containerRef.value.clientHeight

  scene.value = new THREE.Scene()
  scene.value.background = new THREE.Color(0x1a1a2e)
  scene.value.fog = new THREE.Fog(0x1a1a2e, 10, 50)

  camera.value = new THREE.PerspectiveCamera(60, width / height, 0.1, 100)
  camera.value.position.set(5, 3, 8)
  camera.value.lookAt(0, 0, 0)

  renderer.value = new THREE.WebGLRenderer({ antialias: true })
  renderer.value.setSize(width, height)
  renderer.value.setPixelRatio(Math.min(window.devicePixelRatio, 2))
  renderer.value.shadowMap.enabled = true
  renderer.value.shadowMap.type = THREE.PCFSoftShadowMap
  containerRef.value.appendChild(renderer.value.domElement)

  // 光照
  const ambient = new THREE.AmbientLight(0x888888, 0.5)
  scene.value.add(ambient)

  const sun = new THREE.DirectionalLight(0xffeedd, 1)
  sun.position.set(10, 15, 10)
  sun.castShadow = true
  scene.value.add(sun)

  // 地面
  const groundGeo = new THREE.PlaneGeometry(40, 40)
  const groundMat = new THREE.MeshStandardMaterial({ color: 0x3d3d2e, roughness: 0.9 })
  const ground = new THREE.Mesh(groundGeo, groundMat)
  ground.rotation.x = -Math.PI / 2
  ground.receiveShadow = true
  scene.value.add(ground)

  // 创建一个简单的东方风格建筑
  const buildingGroup = new THREE.Group()

  // 建筑主体（红色立柱风格）
  const pillarMat = new THREE.MeshStandardMaterial({ color: 0x8b3a3a, roughness: 0.6 })
  const roofMat = new THREE.MeshStandardMaterial({ color: 0x2a2a2a, roughness: 0.8 })
  const baseMat = new THREE.MeshStandardMaterial({ color: 0x8a7850, roughness: 0.7 })

  // 基座
  const base = new THREE.Mesh(new THREE.BoxGeometry(4, 0.5, 3), baseMat)
  base.position.y = 0.25
  base.castShadow = true
  base.receiveShadow = true
  buildingGroup.add(base)

  // 四根柱子
  for (let i = 0; i < 4; i++) {
    const x = (i % 2 === 0 ? -1.5 : 1.5)
    const z = (i < 2 ? -1 : 1)
    const pillar = new THREE.Mesh(new THREE.CylinderGeometry(0.15, 0.15, 2.5, 12), pillarMat)
    pillar.position.set(x, 1.5, z)
    pillar.castShadow = true
    buildingGroup.add(pillar)
  }

  // 屋顶（斜面）
  const roofShape = new THREE.Shape()
  roofShape.moveTo(-2.5, 0)
  roofShape.lineTo(0, 1.2)
  roofShape.lineTo(2.5, 0)
  roofShape.lineTo(-2.5, 0)

  const roofExtrudeSettings = { depth: 3.5, bevelEnabled: false }
  const roofGeo = new THREE.ExtrudeGeometry(roofShape, roofExtrudeSettings)
  roofGeo.center()
  const roof = new THREE.Mesh(roofGeo, roofMat)
  roof.rotation.x = Math.PI / 2
  roof.position.y = 2.7
  roof.castShadow = true
  buildingGroup.add(roof)

  scene.value.add(buildingGroup)

  // 添加一些树木（简化圆锥体）
  for (let i = 0; i < 12; i++) {
    const angle = (i / 12) * Math.PI * 2
    const dist = 5 + Math.random() * 8
    const treeX = Math.cos(angle) * dist
    const treeZ = Math.sin(angle) * dist

    const trunk = new THREE.Mesh(
      new THREE.CylinderGeometry(0.1, 0.1, 0.8, 6),
      new THREE.MeshStandardMaterial({ color: 0x5c3d2e }),
    )
    trunk.position.set(treeX, 0.4, treeZ)
    trunk.castShadow = true
    scene.value.add(trunk)

    const leaves = new THREE.Mesh(
      new THREE.ConeGeometry(0.8, 2, 8),
      new THREE.MeshStandardMaterial({ color: 0x2d5a3d }),
    )
    leaves.position.set(treeX, 1.8, treeZ)
    leaves.castShadow = true
    scene.value.add(leaves)
  }

  // 背景远山
  const mountainGeo = new THREE.ConeGeometry(20, 8, 6)
  const mountainMat = new THREE.MeshStandardMaterial({ color: 0x2a2a3a, transparent: true, opacity: 0.6 })
  const mountain = new THREE.Mesh(mountainGeo, mountainMat)
  mountain.position.set(0, 2, -20)
  scene.value.add(mountain)

  // 动画
  const clock = new THREE.Clock()
  function animate() {
    animationId = requestAnimationFrame(animate)
    const t = clock.getElapsedTime()

    // 建筑轻微晃动（模拟风吹）
    buildingGroup.rotation.y = Math.sin(t * 0.2) * 0.02

    // 相机缓慢环绕
    camera.value!.position.x = Math.cos(t * 0.1) * 8
    camera.value!.position.z = Math.sin(t * 0.1) * 8
    camera.value!.lookAt(0, 1, 0)

    renderer.value!.render(scene.value!, camera.value!)
  }

  animate()

  // 加载完成
  setTimeout(() => {
    loading.value = false
  }, 500)

  // 窗口大小
  window.addEventListener('resize', () => {
    if (!containerRef.value || !camera.value || !renderer.value) return
    const w = containerRef.value.clientWidth
    const h = containerRef.value.clientHeight
    camera.value.aspect = w / h
    camera.value.updateProjectionMatrix()
    renderer.value.setSize(w, h)
  })
}

onMounted(() => {
  loadProgress.value = 30
  setTimeout(() => {
    loadProgress.value = 80
    setTimeout(() => {
      createDemoScene()
    }, 300)
  }, 300)
})

onUnmounted(() => {
  cancelAnimationFrame(animationId)
  renderer.value?.dispose()
})
</script>

<template>
  <div class="scene-page">
    <!-- 返回按钮 -->
    <div class="back-btn" @click="goBack">
      <el-icon><ArrowLeft /></el-icon>
      退出场景
    </div>

    <!-- 场景信息 -->
    <div class="scene-info">
      <h2>3D 历史场景</h2>
      <p>场景 ID: {{ route.params.id }}</p>
      <p class="phase-tag">Phase 5 精品示例场景</p>
    </div>

    <!-- 3D 容器 -->
    <div ref="containerRef" class="scene-container">
      <!-- 加载画面 -->
      <div v-if="loading" class="loading-overlay">
        <el-icon class="is-loading" :size="48"><Loading /></el-icon>
        <div class="progress-bar">
          <div class="progress-fill" :style="{ width: loadProgress + '%' }"></div>
        </div>
        <p>加载历史场景中...</p>
      </div>
    </div>

    <!-- 场景控制（Phase 5 完善） -->
    <div class="scene-controls">
      <el-button-group>
        <el-button>◀ 播放</el-button>
        <el-button>⏸ 暂停</el-button>
        <el-button>▶ 下一步</el-button>
      </el-button-group>
    </div>
  </div>
</template>

<style scoped>
.scene-page {
  position: fixed;
  inset: 0;
  background: #000;
  z-index: 1000;
}

.back-btn {
  position: absolute;
  top: 20px;
  left: 20px;
  z-index: 10;
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 8px 16px;
  background: rgba(0, 0, 0, 0.6);
  border: 1px solid rgba(255, 255, 255, 0.2);
  border-radius: 6px;
  color: #fff;
  cursor: pointer;
}

.back-btn:hover { background: rgba(0, 0, 0, 0.8); }

.scene-info {
  position: absolute;
  top: 20px;
  right: 20px;
  z-index: 10;
  padding: 16px 20px;
  background: rgba(0, 0, 0, 0.7);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 8px;
  color: #fff;
}

.scene-info h2 { margin: 0 0 8px; font-size: 16px; }
.scene-info p { margin: 4px 0; font-size: 12px; opacity: 0.8; }
.phase-tag { color: var(--accent-primary); font-size: 11px; }

.scene-container {
  width: 100%;
  height: 100%;
}

.loading-overlay {
  position: absolute;
  inset: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 16px;
  background: rgba(0, 0, 0, 0.8);
  color: #fff;
}

.progress-bar {
  width: 200px;
  height: 4px;
  background: rgba(255, 255, 255, 0.2);
  border-radius: 2px;
  overflow: hidden;
}

.progress-fill {
  height: 100%;
  background: var(--accent-primary);
  transition: width 0.3s;
}

.scene-controls {
  position: absolute;
  bottom: 30px;
  left: 50%;
  transform: translateX(-50%);
  z-index: 10;
}
</style>
