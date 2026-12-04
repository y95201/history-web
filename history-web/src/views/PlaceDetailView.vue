<script setup lang="ts">
import { ref, onMounted, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft } from '@element-plus/icons-vue'
import { getPlaceDetail, formatRange } from '@/api/knowledge'
import type { PlaceDetail } from '@/api/knowledge'
import KnowledgeRelations from '@/components/KnowledgeRelations.vue'
import '@/styles/detail.css'

const route = useRoute()
const router = useRouter()

const place = ref<PlaceDetail | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

const yearFilter = computed(() => {
  const y = route.query.year
  return y != null && y !== '' && !Number.isNaN(Number(y)) ? Number(y) : null
})

const PLACE_TYPES: Record<string, string> = {
  ancient_city: '古代城市',
  capital: '都城',
  battlefield: '战场',
  monument: '历史建筑 / 纪念物',
  archaeological_site: '考古遗址',
  birthplace: '出生地',
  religious_site: '宗教场所',
  trade_center: '贸易中心',
  other: '其他',
}

const typeName = computed(() => PLACE_TYPES[place.value?.place_type || ''] || '历史地点')
const hasCoords = computed(() => place.value?.latitude != null && place.value?.longitude != null)
const periodText = computed(() =>
  formatRange(place.value?.start_year ?? place.value?.founded_year, place.value?.end_year ?? place.value?.destroyed_year),
)
const aliases = computed(() => {
  const list: string[] = []
  if (place.value?.original_name) list.push(place.value.original_name)
  if (Array.isArray(place.value?.alternative_names)) list.push(...place.value!.alternative_names!)
  return [...new Set(list)]
})

async function load() {
  loading.value = true
  error.value = null
  try {
    place.value = await getPlaceDetail(Number(route.params.id))
  } catch (e: any) {
    error.value = e?.message || '地点数据加载失败'
  } finally {
    loading.value = false
  }
}

onMounted(load)

function goBack() { router.push('/') }

/** 跳回首页 3D 地球并定位到该地点 */
function locateOnGlobe() {
  if (!hasCoords.value) return
  router.push({
    path: '/',
    query: {
      focusLat: String(place.value!.latitude),
      focusLng: String(place.value!.longitude),
      focusName: place.value!.name,
    },
  })
}
</script>

<template>
  <div class="dp-page">
    <div class="dp-container">
      <div class="dp-back" @click="goBack">
        <el-icon><ArrowLeft /></el-icon>
        返回探索
      </div>

      <div v-if="loading" class="dp-loading">加载地点资料…</div>
      <div v-else-if="error" class="dp-error">{{ error }}</div>

      <template v-else-if="place">
        <div class="dp-card">
          <header class="dp-hero">
            <div class="dp-avatar square">{{ place.name?.slice(0, 1) || '地' }}</div>
            <div class="dp-hero-main">
              <div class="dp-kicker">历史地点 · {{ typeName }}</div>
              <h1 class="dp-title">{{ place.name }}</h1>
              <div class="dp-subtitle">
                <template v-if="place.name_en">{{ place.name_en }}</template>
                <template v-if="place.modern_location"> · 今 {{ place.modern_location }}</template>
              </div>

              <div class="dp-tags">
                <span v-if="place.civilization" class="dp-tag blue">{{ place.civilization.name }}</span>
                <span
                  v-if="place.political_entity"
                  class="dp-tag blue"
                  style="cursor: pointer"
                  @click="router.push(`/graph/political_entity/${place.political_entity.id}`)"
                >{{ place.political_entity.name }}</span>
                <span v-if="place.place_type" class="dp-tag muted">{{ typeName }}</span>
                <span v-if="aliases.length" class="dp-tag muted">又称 {{ aliases.join(' / ') }}</span>
              </div>

              <button v-if="hasCoords" class="dp-btn" @click="locateOnGlobe">
                📍 在 3D 地球上定位
              </button>
            </div>
          </header>

          <div class="dp-body">
            <section v-if="place.description" class="dp-section">
              <h3>地点简介</h3>
              <p class="dp-text">{{ place.description }}</p>
            </section>

            <section class="dp-section">
              <h3>地理与历史信息</h3>
              <div class="dp-grid">
                <div class="dp-kv">
                  <div class="dp-kv-label">历史名称</div>
                  <div class="dp-kv-value">{{ place.name }}</div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">现代位置</div>
                  <div class="dp-kv-value">{{ place.modern_location || '不详' }}</div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">经纬度</div>
                  <div class="dp-kv-value">
                    {{ hasCoords ? `${place.latitude?.toFixed(3)}, ${place.longitude?.toFixed(3)}` : '暂无坐标' }}
                  </div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">存在时期</div>
                  <div class="dp-kv-value">{{ periodText }}</div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">所属文明</div>
                  <div class="dp-kv-value">{{ place.civilization?.name || '不详' }}</div>
                </div>
                <div class="dp-kv">
                  <div class="dp-kv-label">所属政权</div>
                  <div class="dp-kv-value">{{ place.political_entity?.name || '不详' }}</div>
                </div>
              </div>
              <p class="dp-note">
                说明：历史地名与现代行政区划并非同一实体，现代位置为地理对应关系，仅供定位参考。
              </p>
            </section>

            <section v-if="place.historical_significance" class="dp-section">
              <h3>历史意义</h3>
              <p class="dp-text">{{ place.historical_significance }}</p>
            </section>

            <KnowledgeRelations :type="'place'" :id="Number(route.params.id)" :year="yearFilter" title="相关人物 · 事件 · 作品" />
          </div>
        </div>
      </template>
    </div>
  </div>
</template>

<style scoped>
.dp-note {
  margin-top: 12px;
  font-size: 12px;
  color: var(--text-muted);
  line-height: 1.6;
  border-left: 2px solid var(--border-color);
  padding-left: 10px;
}
</style>
