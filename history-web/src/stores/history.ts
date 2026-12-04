import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { getEventsByYear, getPeriods, getRegions, getAvailableYears } from '@/api/history'
import type { HistoricalEvent, HistoricalPeriod, Region } from '@/api/history'

/**
 * 历史探索全局状态
 * 管理：当前年份、历史时期、事件列表、选中地区等
 */
export const useHistoryStore = defineStore('history', () => {
  // ============ 状态 ============

  /** 当前选中的历史年份（负数表示公元前） */
  const currentYear = ref<number>(-500) // 默认公元前 500 年

  /** 当前历史时期 */
  const currentPeriod = ref<HistoricalPeriod | null>(null)

  /** 当前年份的历史事件 */
  const events = ref<HistoricalEvent[]>([])

  /** 所有历史时期 */
  const periods = ref<HistoricalPeriod[]>([])

  /** 所有地区 */
  const regions = ref<Region[]>([])

  /** 系统支持的历史年份列表 */
  const availableYears = ref<number[]>([-500, 100, 750, 1420])

  /** 当前选中的地区（在地球上点击） */
  const selectedRegion = ref<Region | null>(null)

  /** 加载状态 */
  const loading = ref(false)

  /** 模拟数据模式（开发阶段可切换） */
  const mockMode = ref(false)

  // ============ 计算属性 ============

  /** 格式化显示年份（处理公元前） */
  const currentYearDisplay = computed(() => {
    const y = currentYear.value
    if (y < 0) return `公元前 ${Math.abs(y)} 年`
    if (y === 0) return `公元 1 年` // 历史上无公元 0 年
    return `公元 ${y} 年`
  })

  // ============ 方法 ============

  /** 切换年份并加载对应数据 */
  async function setYear(year: number) {
    currentYear.value = year
    await loadEvents()
  }

  /** 加载当前年份的事件 */
  async function loadEvents() {
    loading.value = true
    try {
      if (mockMode.value) {
        // 模拟数据（Phase 4 替换为真实 API）
        events.value = getMockEvents(currentYear.value)
      } else {
        events.value = await getEventsByYear(currentYear.value)
      }
    } catch (err) {
      console.error('加载历史事件失败:', err)
      events.value = []
    } finally {
      loading.value = false
    }
  }

  /** 加载历史时期 */
  async function loadPeriods() {
    try {
      if (mockMode.value) {
        periods.value = getMockPeriods()
      } else {
        periods.value = await getPeriods()
      }
      // 找到当前年份对应的时期
      currentPeriod.value = periods.value.find(
        p => currentYear.value >= p.start_year && currentYear.value <= p.end_year,
      ) || null
    } catch (err) {
      console.error('加载历史时期失败:', err)
    }
  }

  /** 加载地区 */
  async function loadRegions() {
    try {
      if (mockMode.value) {
        regions.value = getMockRegions()
      } else {
        regions.value = await getRegions()
      }
    } catch (err) {
      console.error('加载地区失败:', err)
    }
  }

  /** 加载可用年份 */
  async function loadAvailableYears() {
    try {
      if (!mockMode.value) {
        availableYears.value = await getAvailableYears()
      }
    } catch (err) {
      console.error('加载可用年份失败:', err)
    }
  }

  /** 初始化加载所有数据 */
  async function init() {
    await Promise.all([
      loadPeriods(),
      loadRegions(),
      loadAvailableYears(),
    ])
    await loadEvents()
  }

  /** 选择地区 */
  function selectRegion(region: Region | null) {
    selectedRegion.value = region
  }

  /** 设置 Mock 模式 */
  function setMockMode(enabled: boolean) {
    mockMode.value = enabled
  }

  return {
    // 状态
    currentYear,
    currentPeriod,
    events,
    periods,
    regions,
    availableYears,
    selectedRegion,
    loading,
    mockMode,
    // 计算属性
    currentYearDisplay,
    // 方法
    setYear,
    loadEvents,
    loadPeriods,
    loadRegions,
    init,
    selectRegion,
    setMockMode,
  }
})

// ============ Mock 数据 ============

function getMockPeriods(): HistoricalPeriod[] {
  return [
    { id: 1, name: '古典时代', start_year: -800, end_year: 500, description: '古希腊罗马文明时期' },
    { id: 2, name: '中世纪', start_year: 500, end_year: 1500, description: '欧洲中世纪、伊斯兰黄金时代' },
    { id: 3, name: '文艺复兴与大航海', start_year: 1400, end_year: 1700, description: '文艺复兴、地理大发现' },
  ]
}

function getMockRegions(): Region[] {
  return [
    { id: 1, name: '地中海地区', description: '环绕地中海的文明区域', civilization: '多种文明交汇' },
    { id: 2, name: '东亚', description: '中国、日本、朝鲜半岛等', civilization: '中华文明圈' },
    { id: 3, name: '西亚', description: '两河流域、阿拉伯半岛', civilization: '伊斯兰文明' },
    { id: 4, name: '欧洲', description: '欧洲大陆', civilization: '基督教文明' },
    { id: 5, name: '印度次大陆', description: '南亚次大陆', civilization: '印度文明' },
    { id: 6, name: '美洲', description: '美洲大陆', civilization: '玛雅、印加等' },
  ]
}

function getMockEvents(year: number): HistoricalEvent[] {
  // 根据年份返回不同的模拟事件
  const eventsMap: Record<number, HistoricalEvent[]> = {
    [-500]: [
      {
        id: 1, title: '马拉松战役', start_year: -490, location: '希腊马拉松',
        latitude: 38.15, longitude: 23.97,
        summary: '雅典军队在马拉松平原击败波斯入侵军，捍卫了希腊的自由。',
        year_display: '公元前 490 年',
      },
      {
        id: 2, title: '孔子讲学', start_year: -500, location: '中国山东',
        latitude: 35.6, longitude: 117.0,
        summary: '孔子创立儒家学派，桃李满天下，弟子三千，贤者七十二。',
        year_display: '约公元前 500 年',
      },
      {
        id: 3, title: '释迦牟尼传教', start_year: -500, location: '印度',
        latitude: 25.3, longitude: 82.9,
        summary: '佛教在印度创立，佛陀释迦牟尼开始传播四圣谛与八正道。',
        year_display: '约公元前 500 年',
      },
      {
        id: 4, title: '波斯帝国鼎盛', start_year: -500, location: '伊朗高原',
        latitude: 32.0, longitude: 53.0,
        summary: '阿契美尼德王朝统治着从印度河到地中海的庞大帝国。',
        year_display: '公元前 500 年',
      },
    ],
    [100]: [
      {
        id: 5, title: '罗马帝国鼎盛', start_year: 100, location: '罗马',
        latitude: 41.9, longitude: 12.5,
        summary: '罗马帝国在图拉真统治下达到领土最大时期，横跨三大洲。',
        year_display: '公元 100 年',
      },
      {
        id: 6, title: '东汉鼎盛', start_year: 100, location: '中国洛阳',
        latitude: 34.6, longitude: 112.5,
        summary: '东汉王朝进入稳定繁荣期，造纸术开始推广。',
        year_display: '公元 100 年',
      },
      {
        id: 7, title: '贵霜帝国崛起', start_year: 100, location: '中亚',
        latitude: 34.5, longitude: 69.2,
        summary: '贵霜帝国控制丝绸之路中段，促进东西方贸易和文化交流。',
        year_display: '公元 100 年',
      },
      {
        id: 8, title: '基督教早期传播', start_year: 100, location: '小亚细亚',
        latitude: 39.0, longitude: 35.0,
        summary: '基督教从耶路撒冷向罗马帝国各地传播，使徒们建立教会。',
        year_display: '公元 100 年',
      },
    ],
    [750]: [
      {
        id: 9, title: '阿拔斯王朝建立', start_year: 750, location: '巴格达',
        latitude: 33.3, longitude: 44.4,
        summary: '阿拔斯王朝取代倭马亚王朝，伊斯兰文明进入黄金时代。',
        year_display: '公元 750 年',
      },
      {
        id: 10, title: '唐朝安史之乱前夕', start_year: 750, location: '长安',
        latitude: 34.3, longitude: 108.9,
        summary: '盛唐进入尾声，唐玄宗统治下的繁华即将终结。',
        year_display: '公元 750 年',
      },
      {
        id: 11, title: '日本奈良时代', start_year: 750, location: '奈良',
        latitude: 34.7, longitude: 135.8,
        summary: '日本奈良时代，全面学习唐朝制度文化。',
        year_display: '公元 750 年',
      },
      {
        id: 12, title: '玛雅文明古典期末期', start_year: 750, location: '中美洲',
        latitude: 17.5, longitude: -89.5,
        summary: '玛雅城邦进入鼎盛，建造雄伟的金字塔神庙。',
        year_display: '公元 750 年',
      },
    ],
    [1420]: [
      {
        id: 13, title: '郑和下西洋', start_year: 1405, end_year: 1433, location: '中国',
        latitude: 32.0, longitude: 119.0,
        summary: '明朝郑和七下西洋，远航至东非，是世界航海史上的壮举。',
        year_display: '公元 1405-1433 年',
      },
      {
        id: 14, title: '文艺复兴早期', start_year: 1420, location: '佛罗伦萨',
        latitude: 43.8, longitude: 11.3,
        summary: '意大利文艺复兴开始，布鲁内莱斯基建造佛罗伦萨大教堂穹顶。',
        year_display: '公元 1420 年',
      },
      {
        id: 15, title: '奥斯曼帝国扩张', start_year: 1420, location: '土耳其',
        latitude: 41.0, longitude: 29.0,
        summary: '奥斯曼帝国继续扩张，准备攻占君士坦丁堡。',
        year_display: '公元 1420 年',
      },
      {
        id: 16, title: '印加帝国鼎盛', start_year: 1420, location: '秘鲁',
        latitude: -13.5, longitude: -71.5,
        summary: '印加帝国在瓦伊纳·卡帕克统治下达到鼎盛，控制安第斯山脉。',
        year_display: '公元 1420 年',
      },
    ],
  }

  return eventsMap[year] || []
}
