<script setup lang="ts">
import { ref, watch, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { getKnowledgeEntity, entityRoute, formatRange, ENTITY_COLORS } from '@/api/knowledge'
import type { EntityType, RelationGroup, RelationItem } from '@/api/knowledge'

/**
 * KnowledgeRelations — 统一知识关系展示组件
 *
 * 所有详情页（人物 / 地点 / 作品 / 事件）复用此组件展示关联实体。
 * 关系数据按需从 /api/knowledge/entity/{type}/{id} 加载，避免 N+1 与首屏冗余。
 */
const props = withDefaults(
  defineProps<{
    type: EntityType
    id: number | string
    year?: number | null
    title?: string
    compact?: boolean
    showGraphLink?: boolean
  }>(),
  {
    year: null,
    title: '知识关联',
    compact: false,
    showGraphLink: true,
  },
)

const router = useRouter()

const loading = ref(false)
const error = ref<string | null>(null)
const groups = ref<RelationGroup[]>([])
const total = ref(0)
const collapsed = ref<Record<string, boolean>>({})

const hasData = computed(() => groups.value.length > 0)

async function load() {
  if (!props.id) return
  loading.value = true
  error.value = null
  try {
    const res = await getKnowledgeEntity(
      props.type,
      Number(props.id),
      props.year ?? undefined,
    )
    groups.value = res.groups || []
    total.value = res.relations?.length || 0
  } catch (e: any) {
    error.value = e?.message || '知识关系加载失败'
    groups.value = []
  } finally {
    loading.value = false
  }
}

onMounted(load)
watch(() => [props.type, props.id, props.year], load)

function toggleGroup(type: string) {
  collapsed.value = { ...collapsed.value, [type]: !collapsed.value[type] }
}

function goTarget(item: RelationItem) {
  router.push(entityRoute(item.other))
}

function openGraph() {
  router.push(`/graph/${props.type}/${props.id}`)
}

function typeColor(type: string): string {
  return ENTITY_COLORS[type] || '#6b9bcf'
}

function confidenceClass(level: string): string {
  if (level === 'verified') return 'conf-verified'
  if (level === 'probable') return 'conf-probable'
  if (level === 'disputed') return 'conf-disputed'
  return 'conf-uncertain'
}

function itemTime(item: RelationItem): string {
  if (item.start_year == null && item.end_year == null) return ''
  return formatRange(item.start_year, item.end_year)
}
</script>

<template>
  <section class="kr-section">
    <header class="kr-header">
      <h2 class="kr-title">
        {{ title }}
        <span v-if="total" class="kr-count">{{ total }}</span>
      </h2>
      <button v-if="showGraphLink" class="kr-graph-btn" @click="openGraph">
        打开知识图谱 →
      </button>
    </header>

    <div v-if="loading" class="kr-loading">
      <span class="dot"></span><span class="dot"></span><span class="dot"></span>
      加载关联数据…
    </div>

    <div v-else-if="error" class="kr-error">{{ error }}</div>

    <div v-else-if="!hasData" class="kr-empty">
      暂无可靠来源的关联记录
    </div>

    <div v-else class="kr-groups">
      <div v-for="group in groups" :key="group.type" class="kr-group">
        <button class="kr-group-head" @click="toggleGroup(group.type)">
          <span class="kr-dot" :style="{ background: typeColor(group.type) }"></span>
          <span class="kr-group-label">{{ group.label }}</span>
          <span class="kr-group-num">{{ group.items.length }}</span>
          <span class="kr-chevron" :class="{ open: !collapsed[group.type] }">▾</span>
        </button>

        <ul v-show="!collapsed[group.type]" class="kr-list">
          <li
            v-for="item in group.items"
            :key="item.relation_id + '-' + item.other.key"
            class="kr-item"
            @click="goTarget(item)"
          >
            <div class="kr-item-main">
              <span class="kr-item-name">{{ item.other.name }}</span>
              <span class="kr-relation-tag">{{ item.relation_label }}</span>
              <span
                v-if="item.confidence_level !== 'verified'"
                class="kr-conf"
                :class="confidenceClass(item.confidence_level)"
              >{{ item.confidence_label }}</span>
            </div>

            <div v-if="item.other.summary && !compact" class="kr-item-summary">
              {{ item.other.summary }}
            </div>

            <div class="kr-item-meta">
              <span v-if="item.other.time" class="kr-time">{{ item.other.time }}</span>
              <span v-if="itemTime(item)" class="kr-time">关系有效期：{{ itemTime(item) }}</span>
              <span v-if="item.source_reference" class="kr-source">
                来源：{{ item.source_reference.title }}
              </span>
              <span v-else-if="item.source_note" class="kr-source">{{ item.source_note }}</span>
            </div>

            <div v-if="item.source_note && item.source_reference && !compact" class="kr-note">
              {{ item.source_note }}
            </div>
          </li>
        </ul>
      </div>
    </div>
  </section>
</template>

<style scoped>
.kr-section {
  background: var(--bg-secondary);
  border: 1px solid var(--border-color);
  border-radius: 12px;
  padding: 20px 22px;
}

.kr-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 14px;
}

.kr-title {
  font-size: 17px;
  font-weight: 600;
  color: var(--text-primary);
  margin: 0;
  display: flex;
  align-items: center;
  gap: 8px;
}

.kr-count {
  font-size: 12px;
  font-weight: 500;
  color: var(--bg-primary);
  background: var(--accent-primary);
  border-radius: 10px;
  padding: 1px 8px;
}

.kr-graph-btn {
  background: transparent;
  border: 1px solid var(--accent-primary);
  color: var(--accent-primary);
  border-radius: 6px;
  padding: 5px 12px;
  font-size: 12px;
  cursor: pointer;
  transition: all 0.15s;
  white-space: nowrap;
}
.kr-graph-btn:hover {
  background: var(--accent-primary);
  color: var(--bg-primary);
}

.kr-loading {
  display: flex;
  align-items: center;
  gap: 6px;
  color: var(--text-muted);
  font-size: 13px;
  padding: 16px 0;
}
.dot {
  width: 5px; height: 5px; border-radius: 50%;
  background: var(--accent-primary);
  animation: blink 1.2s infinite ease-in-out;
}
.dot:nth-child(2) { animation-delay: 0.2s; }
.dot:nth-child(3) { animation-delay: 0.4s; }
@keyframes blink { 0%, 80%, 100% { opacity: 0.25 } 40% { opacity: 1 } }

.kr-error {
  color: var(--accent-danger);
  font-size: 13px;
  padding: 14px 0;
}

.kr-empty {
  color: var(--text-muted);
  font-size: 13px;
  padding: 16px 0;
}

.kr-groups { display: flex; flex-direction: column; gap: 14px; }

.kr-group {
  border: 1px solid var(--border-color);
  border-radius: 10px;
  overflow: hidden;
}

.kr-group-head {
  width: 100%;
  display: flex;
  align-items: center;
  gap: 8px;
  background: var(--bg-tertiary);
  border: none;
  padding: 10px 14px;
  cursor: pointer;
  color: var(--text-secondary);
  font-size: 13px;
  font-weight: 500;
}

.kr-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  flex: none;
}

.kr-group-label { flex: 1; text-align: left; }

.kr-group-num {
  font-size: 11px;
  color: var(--text-muted);
  background: rgba(255, 255, 255, 0.06);
  border-radius: 8px;
  padding: 1px 7px;
}

.kr-chevron {
  transition: transform 0.2s;
  font-size: 11px;
}
.kr-chevron.open { transform: rotate(180deg); }

.kr-list { list-style: none; margin: 0; padding: 0; }

.kr-item {
  padding: 12px 14px;
  border-top: 1px solid var(--border-color);
  cursor: pointer;
  transition: background 0.15s;
}
.kr-item:hover { background: rgba(212, 168, 83, 0.06); }

.kr-item-main {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.kr-item-name {
  color: var(--text-primary);
  font-size: 14px;
  font-weight: 500;
}

.kr-relation-tag {
  font-size: 11px;
  color: var(--accent-secondary);
  border: 1px solid rgba(107, 155, 207, 0.35);
  border-radius: 10px;
  padding: 0 8px;
}

.kr-conf {
  font-size: 11px;
  border-radius: 10px;
  padding: 0 8px;
}
.conf-verified { color: #6ba86e; border: 1px solid rgba(107, 168, 110, 0.4); }
.conf-probable { color: #d4a853; border: 1px solid rgba(212, 168, 83, 0.4); }
.conf-disputed { color: #c85a54; border: 1px solid rgba(200, 90, 84, 0.4); }
.conf-uncertain { color: var(--text-muted); border: 1px solid var(--border-color); }

.kr-item-summary {
  color: var(--text-secondary);
  font-size: 12.5px;
  line-height: 1.6;
  margin-top: 6px;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.kr-item-meta {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  margin-top: 6px;
  font-size: 11.5px;
  color: var(--text-muted);
}

.kr-source::before { content: '📖 '; }

.kr-note {
  margin-top: 6px;
  font-size: 11.5px;
  color: var(--text-muted);
  border-left: 2px solid var(--border-color);
  padding-left: 8px;
  line-height: 1.5;
}
</style>
