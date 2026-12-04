<script setup lang="ts">
import { ref, onMounted, onUnmounted, computed, nextTick, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft } from '@element-plus/icons-vue'
import { ElMessage } from 'element-plus'
import * as echarts from 'echarts/core'
import { GraphChart } from 'echarts/charts'
import { TooltipComponent, LegendComponent } from 'echarts/components'
import { CanvasRenderer } from 'echarts/renderers'
import {
  getKnowledgeGraph,
  entityRoute,
  ENTITY_COLORS,
} from '@/api/knowledge'
import type { GraphNode, GraphEdge, EntityType } from '@/api/knowledge'
import '@/styles/detail.css'

echarts.use([GraphChart, TooltipComponent, LegendComponent, CanvasRenderer])

const route = useRoute()
const router = useRouter()

const chartEl = ref<HTMLDivElement | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

const nodes = ref<GraphNode[]>([])
const edges = ref<GraphEdge[]>([])
const centerKey = ref('')
const truncated = ref(false)
const expanding = ref(false)

const selectedNode = ref<GraphNode | null>(null)
const selectedEdge = ref<GraphEdge | null>(null)

const entityTypes = ref<Record<string, string>>({})
const maxNodes = 120

let chart: echarts.ECharts | null = null

const type = computed(() => route.params.type as EntityType)
const id = computed(() => Number(route.params.id))

/** 当前已出现的实体类型（用于筛选器） */
const presentTypes = computed(() => {
  const set = new Set(nodes.value.map((n) => n.type))
  return Object.keys(entityTypes.value).filter((t) => set.has(t as any))
})

const activeTypes = ref<Set<string>>(new Set())

function color(type: string): string {
  return ENTITY_COLORS[type] || '#6b9bcf'
}

function buildOption() {
  const visibleNodes = nodes.value.filter((n) => activeTypes.value.has(n.type))
  const visibleKeys = new Set(visibleNodes.map((n) => n.key))
  const visibleEdges = edges.value.filter(
    (e) => visibleKeys.has(e.source) && visibleKeys.has(e.target),
  )

  const categories = Object.keys(entityTypes.value)
    .filter((t) => presentTypes.value.includes(t))
    .map((t) => ({ name: entityTypes.value[t], itemStyle: { color: color(t) } }))
  const catIndex = (t: string) => categories.findIndex((c) => c.name === entityTypes.value[t])

  return {
    backgroundColor: 'transparent',
    tooltip: {
      trigger: 'item',
      backgroundColor: 'rgba(14,20,36,0.95)',
      borderColor: '#2a3244',
      textStyle: { color: '#e8eaf0', fontSize: 12 },
      formatter: (params: any) => {
        if (params.dataType === 'edge') {
          const d = params.data
          let html = `<b>${d.label}</b>`
          if (d.confidence_label) html += `<br/>可信度：${d.confidence_label}`
          if (d.source_note) html += `<br/><span style="color:#a0a8b8">${d.source_note}</span>`
          if (d.source_reference?.title) html += `<br/>来源：${d.source_reference.title}`
          return html
        }
        const n = params.data.raw as GraphNode
        let html = `<b>${n.name}</b><br/><span style="color:#a0a8b8">${n.type_label}</span>`
        if (n.time) html += `<br/>${n.time}`
        if (n.summary) html += `<br/><span style="color:#a0a8b8;font-size:11px">${n.summary.slice(0, 60)}…</span>`
        return html
      },
    },
    legend: {
      show: false,
    },
    animationDuration: 500,
    series: [
      {
        type: 'graph',
        layout: 'force',
        roam: true,
        draggable: true,
        focusNodeAdjacency: true,
        categories,
        data: visibleNodes.map((n) => ({
          name: n.name,
          raw: n,
          value: n.key,
          symbolSize: n.key === centerKey.value ? 46 : n.type === 'civilization' ? 30 : 26,
          itemStyle: {
            color: color(n.type),
            borderColor: n.key === centerKey.value ? '#fff' : 'rgba(255,255,255,0.25)',
            borderWidth: n.key === centerKey.value ? 2.5 : 1,
            shadowBlur: n.key === centerKey.value ? 18 : 6,
            shadowColor: color(n.type),
          },
          label: {
            show: true,
            position: 'right',
            color: '#cfd6e4',
            fontSize: 11,
            formatter: n.name.length > 10 ? n.name.slice(0, 9) + '…' : n.name,
          },
          category: catIndex(n.type),
        })),
        links: visibleEdges.map((e) => {
          const s = nodes.value.find((n) => n.key === e.source)
          const t = nodes.value.find((n) => n.key === e.target)
          return {
            source: s?.name,
            target: t?.name,
            label: {
              show: true,
              formatter: e.label,
              fontSize: 9,
              color: '#8b93a5',
            },
            lineStyle: {
              color: 'rgba(120,135,160,0.45)',
              width: 1.2,
              curveness: 0.12,
            },
            raw: e,
            label2: e.label,
            confidence_label: e.confidence_label,
            source_note: e.source_note,
            source_reference: e.source_reference,
          }
        }),
        force: {
          repulsion: 320,
          edgeLength: [90, 170],
          gravity: 0.08,
          layoutAnimation: true,
        },
        lineStyle: { opacity: 0.6 },
        emphasis: {
          focus: 'adjacency',
          lineStyle: { width: 2.4, color: '#d4a853' },
          label: { fontSize: 13, color: '#ffffff' },
        },
      },
    ],
  }
}

function renderChart() {
  if (!chartEl.value) return
  if (!chart) {
    chart = echarts.init(chartEl.value)
    chart.on('click', (params: any) => {
      if (params.dataType === 'edge') {
        selectedEdge.value = params.data.raw as GraphEdge
        selectedNode.value = null
        return
      }
      const node = (params.data?.raw) as GraphNode | undefined
      if (node) {
        selectedNode.value = node
        selectedEdge.value = null
      }
    })
  }
  chart.setOption(buildOption() as any, true)
}

async function loadRoot() {
  loading.value = true
  error.value = null
  try {
    const data = await getKnowledgeGraph(type.value, id.value, { depth: 1, limit: 30 })
    entityTypes.value = data.meta.entity_types
    nodes.value = data.nodes
    edges.value = data.edges
    centerKey.value = data.center
    truncated.value = data.truncated
    if (activeTypes.value.size === 0) {
      activeTypes.value = new Set(Object.keys(entityTypes.value))
    }
    // 未注册的类型也允许显示
    for (const n of data.nodes) {
      if (!entityTypes.value[n.type]) {
        entityTypes.value[n.type] = n.type_label
      }
    }
    await nextTick()
    renderChart()
  } catch (e: any) {
    error.value = e?.message || '知识图谱加载失败'
  } finally {
    loading.value = false
  }
}

/** 展开某个节点的一层邻居（去重后合并，限制总量） */
async function expandNode(node: GraphNode) {
  if (expanding.value) return
  expanding.value = true
  try {
    const data = await getKnowledgeGraph(node.type, node.id, { depth: 1, limit: 20 })
    const existing = new Set(nodes.value.map((n) => n.key))
    const addNodes = data.nodes.filter((n) => !existing.has(n.key))
    const room = maxNodes - nodes.value.length
    if (room <= 0) {
      ElMessage.warning(`节点数已达上限 ${maxNodes}，请手动筛选后再展开`)
      return
    }
    const merged = [...nodes.value, ...addNodes.slice(0, room)]
    const edgeKeys = new Set(
      edges.value.map((e) => `${e.source}>${e.relation_type}>${e.target}`),
    )
    const addEdges = data.edges.filter(
      (e) => !edgeKeys.has(`${e.source}>${e.relation_type}>${e.target}`),
    )
    nodes.value = merged
    edges.value = [...edges.value, ...addEdges]
    for (const n of merged) {
      if (!entityTypes.value[n.type]) entityTypes.value[n.type] = n.type_label
    }
    // 新类型自动加入筛选
    activeTypes.value = new Set([...activeTypes.value, ...merged.map((n) => n.type)])
    await nextTick()
    renderChart()
  } catch (e) {
    console.warn('展开失败', e)
  } finally {
    expanding.value = false
  }
}

function toggleType(t: string) {
  const next = new Set(activeTypes.value)
  if (next.has(t)) next.delete(t)
  else next.add(t)
  activeTypes.value = next
  renderChart()
}

function openNode(node: GraphNode) {
  const target = entityRoute(node)
  if (node.key === centerKey.value) return
  router.push(target)
}

function onResize() {
  chart?.resize()
}

onMounted(async () => {
  await loadRoot()
  window.addEventListener('resize', onResize)
})

onUnmounted(() => {
  window.removeEventListener('resize', onResize)
  chart?.dispose()
  chart = null
})

watch(() => [route.params.type, route.params.id], loadRoot)
</script>

<template>
  <div class="dp-page">
    <div class="dp-container graph-container">
      <div class="graph-topbar">
        <div class="dp-back" @click="router.push('/')">
          <el-icon><ArrowLeft /></el-icon>
          返回首页
        </div>
        <div class="graph-title">
          知识图谱
          <span class="graph-sub">{{ nodes.length }} 个节点 · {{ edges.length }} 条关系</span>
        </div>
      </div>

      <!-- 类型筛选 -->
      <div class="graph-filters">
        <span class="filter-label">实体类型筛选：</span>
        <button
          v-for="t in presentTypes"
          :key="t"
          class="filter-chip"
          :class="{ off: !activeTypes.has(t) }"
          :style="{ borderColor: color(t), color: activeTypes.has(t) ? color(t) : 'var(--text-muted)' }"
          @click="toggleType(t)"
        >
          <span class="chip-dot" :style="{ background: activeTypes.has(t) ? color(t) : 'transparent' }"></span>
          {{ entityTypes[t] }}
        </button>
        <span v-if="truncated" class="graph-warn">已按上限截断，可点击节点展开更多</span>
      </div>

      <div class="graph-layout">
        <div class="graph-canvas-wrap">
          <div v-if="loading" class="dp-loading">构建知识图谱…</div>
          <div v-else-if="error" class="dp-error">{{ error }}</div>
          <div ref="chartEl" class="graph-canvas" v-show="!loading && !error"></div>
        </div>

        <!-- 侧边详情 -->
        <aside class="graph-side">
          <div v-if="selectedNode" class="side-card">
            <div class="side-kicker">{{ selectedNode.type_label }}</div>
            <h3 class="side-title">{{ selectedNode.name }}</h3>
            <div v-if="selectedNode.time" class="side-time">{{ selectedNode.time }}</div>
            <p v-if="selectedNode.summary" class="side-summary">{{ selectedNode.summary }}</p>
            <div class="side-actions">
              <button class="dp-btn" :disabled="expanding" @click="expandNode(selectedNode)">
                {{ expanding ? '展开中…' : '展开下一层' }}
              </button>
              <button
                v-if="selectedNode.key !== centerKey"
                class="dp-btn solid"
                @click="openNode(selectedNode)"
              >打开详情</button>
            </div>
          </div>

          <div v-else-if="selectedEdge" class="side-card">
            <div class="side-kicker">关系</div>
            <h3 class="side-title">{{ selectedEdge.label }}</h3>
            <div class="side-time">
              可信度：{{ selectedEdge.confidence_label }}
              <template v-if="selectedEdge.start_year != null || selectedEdge.end_year != null">
                · 有效期 {{ selectedEdge.start_year ?? '?' }} — {{ selectedEdge.end_year ?? '?' }}
              </template>
            </div>
            <p v-if="selectedEdge.source_note" class="side-summary">{{ selectedEdge.source_note }}</p>
            <p v-if="selectedEdge.source_reference" class="side-source">
              来源：{{ selectedEdge.source_reference.title }}
              <template v-if="selectedEdge.source_reference.author">（{{ selectedEdge.source_reference.author }}）</template>
            </p>
            <p v-else class="side-source">该关系暂未关联文献来源</p>
          </div>

          <div v-else class="side-card side-empty">
            <p>点击节点查看详情与「展开下一层」</p>
            <p>点击连线查看关系说明与来源</p>
            <p class="side-tip">拖动节点可调整布局，滚轮缩放，拖拽画布平移</p>
          </div>

          <!-- 图例 -->
          <div class="side-legend">
            <div class="legend-title">图例</div>
            <div v-for="t in presentTypes" :key="t" class="legend-row">
              <span class="legend-dot" :style="{ background: color(t) }"></span>
              {{ entityTypes[t] }}
              <span class="legend-num">{{ nodes.filter((n) => n.type === t).length }}</span>
            </div>
          </div>
        </aside>
      </div>
    </div>
  </div>
</template>

<style scoped>
.graph-container { max-width: 1240px; }

.graph-topbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 12px;
}
.graph-topbar .dp-back { margin-bottom: 0; }

.graph-title {
  font-size: 18px;
  font-weight: 600;
  color: var(--text-primary);
}
.graph-sub {
  font-size: 12px;
  color: var(--text-muted);
  font-weight: 400;
  margin-left: 8px;
}

.graph-filters {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-bottom: 12px;
}
.filter-label { font-size: 12px; color: var(--text-muted); }
.filter-chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: var(--bg-secondary);
  border: 1px solid var(--border-color);
  border-radius: 14px;
  padding: 4px 12px;
  font-size: 12px;
  cursor: pointer;
  transition: all 0.15s;
}
.filter-chip.off { opacity: 0.45; }
.chip-dot {
  width: 7px; height: 7px; border-radius: 50%;
  border: 1px solid currentColor;
}
.graph-warn {
  font-size: 11px;
  color: var(--accent-primary);
  margin-left: auto;
}

.graph-layout {
  display: flex;
  gap: 14px;
  align-items: stretch;
}

.graph-canvas-wrap {
  flex: 1;
  min-width: 0;
  height: 660px;
  background:
    radial-gradient(circle at 50% 40%, rgba(30, 40, 62, 0.55), transparent 65%),
    var(--bg-secondary);
  border: 1px solid var(--border-color);
  border-radius: 12px;
  position: relative;
  overflow: hidden;
}
.graph-canvas { width: 100%; height: 100%; }

.graph-side {
  width: 280px;
  flex: none;
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.side-card {
  background: var(--bg-secondary);
  border: 1px solid var(--border-color);
  border-radius: 12px;
  padding: 16px;
}
.side-kicker {
  font-size: 11px;
  color: var(--accent-primary);
  letter-spacing: 1px;
  margin-bottom: 6px;
}
.side-title {
  font-size: 17px;
  color: var(--text-primary);
  margin: 0 0 6px;
  line-height: 1.4;
}
.side-time { font-size: 12px; color: var(--text-muted); margin-bottom: 8px; }
.side-summary {
  font-size: 13px;
  color: var(--text-secondary);
  line-height: 1.7;
  margin: 0 0 10px;
}
.side-source {
  font-size: 12px;
  color: var(--text-muted);
  margin: 0;
  border-top: 1px solid var(--border-color);
  padding-top: 8px;
}
.side-actions { display: flex; gap: 8px; flex-wrap: wrap; }

.side-empty p {
  font-size: 13px;
  color: var(--text-secondary);
  margin: 0 0 8px;
  line-height: 1.6;
}
.side-tip { font-size: 11.5px !important; color: var(--text-muted) !important; }

.side-legend {
  background: var(--bg-secondary);
  border: 1px solid var(--border-color);
  border-radius: 12px;
  padding: 12px 16px;
}
.legend-title {
  font-size: 12px;
  color: var(--text-muted);
  margin-bottom: 8px;
}
.legend-row {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12.5px;
  color: var(--text-secondary);
  padding: 3px 0;
}
.legend-dot { width: 9px; height: 9px; border-radius: 50%; }
.legend-num {
  margin-left: auto;
  font-size: 11px;
  color: var(--text-muted);
}

@media (max-width: 900px) {
  .graph-layout { flex-direction: column; }
  .graph-side { width: 100%; flex-direction: row; flex-wrap: wrap; }
  .graph-side > * { flex: 1 1 240px; }
  .graph-canvas-wrap { height: 460px; }
}
</style>
