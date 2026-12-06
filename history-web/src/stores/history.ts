import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import {
  getEventsByYear,
  getPeriods,
  getRegions,
  getAvailableYears,
  normalizeEvent,
  formatYear,
  getHistoricalRegionsByYear,
} from '@/api/history'
import type { HistoricalEvent, HistoricalPeriod, Region, HistoricalRegion } from '@/api/history'
import { getRoutes } from '@/api/routes'
import type { HistoricalRoute } from '@/api/routes'

/**
 * 历史探索全局状态
 * 管理：当前年份、选中事件、事件列表、历史时期、地区
 */
export const useHistoryStore = defineStore('history', () => {
  // ============ 状态 ============

  /** 当前选中的历史年份（负数表示公元前） */
  const currentYear = ref<number>(-500)

  /** 当前历史时期 */
  const currentPeriod = ref<HistoricalPeriod | null>(null)

  /** 当前年份范围过滤后的事件 */
  const events = ref<HistoricalEvent[]>([])

  /** 全量事件（时间轴完整事件，用于本地过滤） */
  const allEvents = ref<HistoricalEvent[]>([])

  /** 当前选中的事件（地球高亮 + 信息面板） */
  const selectedEvent = ref<HistoricalEvent | null>(null)

  /** 所有历史时期 */
  const periods = ref<HistoricalPeriod[]>([])

  /** 所有地区 */
  const regions = ref<Region[]>([])

  /** 系统支持的历史年份列表 */
  const availableYears = ref<number[]>([-500, 100, 750, 1420])

  /** 当前年份的历史区域（带 GeoJSON 边界） */
  const historicalRegions = ref<HistoricalRegion[]>([])

  /** 选中的历史区域 */
  const selectedRegion = ref<HistoricalRegion | null>(null)

  /** 全部历史路线（只加载一次，年份过滤在前端进行） */
  const routes = ref<HistoricalRoute[]>([])
  const routesLoaded = ref(false)

  /** 当前激活的路线（用于地球高亮 + 播放） */
  const activeRouteId = ref<number | null>(null)

  /** 加载状态 */
  const loading = ref(false)

  /** 模拟数据模式（默认关闭：生产环境使用真实 API） */
  const mockMode = ref(false)

  // ============ 计算属性 ============

  /** 格式化显示年份（处理公元前 + 无公元 0 年） */
  const currentYearDisplay = computed(() => {
    return formatYear(currentYear.value)
  })

  // ============ 方法 ============

  /** 切换年份并加载/过滤事件 */
  async function setYear(year: number) {
    // 若年份没变且已选中该年份的数据，跳过（避免重复请求）
    currentYear.value = year
    // 切换年份时取消选中（选中的事件可能不在新年份范围）
    selectedEvent.value = null

    await loadEvents()
  }

  /**
   * 判断事件是否在当前年份范围
   * 规则：
   *   - 有 end_year：start_year <= year <= end_year
   *   - 无 end_year：|start_year - year| <= 50（50 年窗口）
   *   - 精确匹配优先
   */
  function isEventInYearRange(event: HistoricalEvent, year: number): boolean {
    const start = event.start_year
    const end = event.end_year

    if (end && end !== start) {
      // 事件持续多年：年份落在区间内
      return year >= start && year <= end
    }
    // 单年事件：50 年窗口
    return Math.abs(start - year) <= 50
  }

  /** 加载当前年份的事件 + 历史区域 */
  async function loadEvents() {
    loading.value = true
    try {
      if (mockMode.value) {
        if (allEvents.value.length === 0) {
          allEvents.value = getMockAllEvents()
        }
        events.value = allEvents.value.filter((e) =>
          isEventInYearRange(e, currentYear.value),
        )
        // Mock 模式下区域也从全量过滤
        historicalRegions.value = getMockHistoricalRegions().filter(
          (r) => r.start_year <= currentYear.value && r.end_year >= currentYear.value,
        )
      } else {
        const [ev, regs] = await Promise.all([
          getEventsByYear(currentYear.value).catch(() => []),
          getHistoricalRegionsByYear(currentYear.value).catch(() => []),
        ])
        events.value = ev
        historicalRegions.value = regs
      }

      // 同步当前历史时期
      currentPeriod.value =
        periods.value.find(
          (p) =>
            currentYear.value >= p.start_year &&
            currentYear.value <= p.end_year,
        ) || null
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

  /** 选中事件（用于 Globe 高亮 + 信息面板） */
  function selectEvent(event: HistoricalEvent | null) {
    selectedEvent.value = event
  }

  /** 取消选中 */
  function clearSelection() {
    selectedEvent.value = null
  }

  /** 选中历史区域 */
  function selectRegion(region: HistoricalRegion | null) {
    selectedRegion.value = region
    // 选中区域时自动取消事件选中（避免两个面板同时显示）
    if (region) selectedEvent.value = null
  }

  /** 取消区域选中 */
  function clearRegionSelection() {
    selectedRegion.value = null
  }

  /** 上一个年份 */
  function prevYear() {
    const current = currentYear.value
    // 在 availableYears 中找比当前小的最接近的那个
    const smaller = availableYears.value.filter((y) => y < current)
    if (smaller.length > 0) {
      setYear(Math.max(...smaller))
    }
  }

  /** 下一个年份 */
  function nextYear() {
    const current = currentYear.value
    const larger = availableYears.value.filter((y) => y > current)
    if (larger.length > 0) {
      setYear(Math.min(...larger))
    }
  }

  /** 加载历史路线（一次，后续前端过滤） */
  async function loadRoutes(force = false) {
    if (routesLoaded.value && !force) return
    try {
      routes.value = await getRoutes({})
      routesLoaded.value = true
    } catch (err) {
      console.error('加载历史路线失败:', err)
      routes.value = []
    }
  }

  /** 当前年份有效的路线（时间缺失视为长期有效） */
  const effectiveRoutes = computed(() => {
    const y = currentYear.value
    return routes.value.filter((r) => {
      if (r.start_year == null && r.end_year == null) return true
      const startOk = r.start_year == null || r.start_year <= y
      const endOk = r.end_year == null || r.end_year >= y
      return startOk && endOk
    })
  })

  /** 设置激活路线 */
  function setActiveRoute(id: number | null) {
    activeRouteId.value = id
  }

  /** 初始化加载所有数据 */
  async function init() {
    await Promise.all([loadPeriods(), loadRegions(), loadAvailableYears(), loadRoutes()])
    await loadEvents()
  }

  /** 设置 Mock 模式 */
  function setMockMode(enabled: boolean) {
    mockMode.value = enabled
    if (enabled) {
      allEvents.value = getMockAllEvents()
      events.value = allEvents.value.filter((e) =>
        isEventInYearRange(e, currentYear.value),
      )
    } else {
      loadEvents()
    }
  }

  return {
    // 状态
    currentYear,
    currentPeriod,
    events,
    allEvents,
    selectedEvent,
    periods,
    regions,
    availableYears,
    historicalRegions,
    selectedRegion,
    routes,
    routesLoaded,
    activeRouteId,
    effectiveRoutes,
    loading,
    mockMode,
    // 计算属性
    currentYearDisplay,
    // 方法
    setYear,
    loadEvents,
    loadPeriods,
    loadRegions,
    loadRoutes,
    init,
    selectEvent,
    clearSelection,
    prevYear,
    nextYear,
    setMockMode,
    isEventInYearRange,
    // 区域相关
    selectRegion,
    clearRegionSelection,
    // 路线相关
    setActiveRoute,
  }
})

// ============ Mock 数据（12+ 条事件，分布于 4 个年份）============

/** 全部 mock 事件 */
function getMockAllEvents(): HistoricalEvent[] {
  // 使用 normalizeEvent 统一处理，避免 store 和 API 层处理两套格式
  const raw = [
    // === 公元前 500 年（古典时代）===
    {
      id: 1, title: '马拉松战役', start_year: -490,
      location_name: '希腊马拉松平原',
      latitude: '38.15', longitude: '23.97',
      summary: '雅典军队 10000 人在马拉松平原击败波斯入侵军 25000 人，捍卫希腊城邦自由。',
      civilization: '古希腊', source: '希罗多德《历史》', importance: 4,
    },
    {
      id: 2, title: '孔子讲学', start_year: -500,
      location_name: '中国山东曲阜',
      latitude: '35.60', longitude: '117.00',
      summary: '孔子（名丘，字仲尼）创立儒家学派，弟子三千，贤者七十二，奠定中华文明核心价值观。',
      civilization: '中华文明', source: '《论语》《史记·孔子世家》', importance: 5,
    },
    {
      id: 3, title: '释迦牟尼传教', start_year: -500,
      location_name: '印度鹿野苑',
      latitude: '25.30', longitude: '82.90',
      summary: '佛教创始人乔达摩·悉达多（释迦牟尼）开始传播四圣谛与八正道，佛教在印度兴起。',
      civilization: '印度文明', source: '《佛本生经》', importance: 5,
    },
    {
      id: 4, title: '波斯帝国鼎盛', start_year: -500,
      location_name: '伊朗高原',
      latitude: '32.00', longitude: '53.00',
      summary: '阿契美尼德王朝（大流士一世）统治着从印度河到地中海、从黑海到埃及的庞大帝国。',
      civilization: '波斯文明', source: '希罗多德《历史》', importance: 3,
    },
    {
      id: 5, title: '希波战争爆发', start_year: -499, end_year: -449,
      location_name: '地中海',
      latitude: '36.00', longitude: '25.00',
      summary: '希腊城邦联合抵抗波斯帝国入侵，持续 50 年的战争深刻影响了西方文明进程。',
      civilization: '多种文明交汇', source: '修昔底德《伯罗奔尼撒战争史》', importance: 4,
    },

    // === 公元 100 年（罗马帝国鼎盛）===
    {
      id: 6, title: '罗马帝国鼎盛', start_year: 100,
      location_name: '罗马城',
      latitude: '41.90', longitude: '12.50',
      summary: '图拉真皇帝统治下，罗马帝国领土达到最大时期（约 500 万平方公里），横跨欧亚非三大洲。',
      civilization: '罗马文明', source: '塔西佗《编年史》', importance: 5,
    },
    {
      id: 7, title: '东汉鼎盛', start_year: 100,
      location_name: '中国洛阳',
      latitude: '34.60', longitude: '112.50',
      summary: '东汉王朝进入稳定繁荣期，蔡伦改进造纸术（约 105 年），张骞开辟的丝绸之路繁忙。',
      civilization: '中华文明', source: '《后汉书》', importance: 4,
    },
    {
      id: 8, title: '贵霜帝国崛起', start_year: 100,
      location_name: '中亚巴克特里亚',
      latitude: '34.50', longitude: '69.20',
      summary: '贵霜帝国控制丝绸之路中段（今阿富汗、巴基斯坦、印度北部），促进东西方贸易与佛教艺术交流。',
      civilization: '印度-伊朗文明', source: '《后汉书·西域传》', importance: 3,
    },
    {
      id: 9, title: '基督教早期传播', start_year: 100,
      location_name: '小亚细亚（今土耳其）',
      latitude: '39.00', longitude: '35.00',
      summary: '基督教从耶路撒冷向罗马帝国各地传播，保罗建立多个教会，《新约》各卷陆续成书。',
      civilization: '基督教文明', source: '《使徒行传》', importance: 4,
    },

    // === 公元 750 年（中世纪 / 伊斯兰黄金时代）===
    {
      id: 10, title: '阿拔斯王朝建立', start_year: 750,
      location_name: '伊拉克 Baghdad',
      latitude: '33.30', longitude: '44.40',
      summary: '阿拔斯王朝取代倭马亚王朝，建都巴格达，伊斯兰文明进入黄金时代（750-1258）。',
      civilization: '伊斯兰文明', source: '《伊斯兰百科全书》', importance: 5,
    },
    {
      id: 11, title: '唐朝天宝年间', start_year: 750, end_year: 755,
      location_name: '中国长安',
      latitude: '34.30', longitude: '108.90',
      summary: '唐玄宗统治下的盛唐，人口达 5300 万，长安为世界最大城市。安史之乱（755）即将爆发。',
      civilization: '中华文明', source: '《旧唐书》', importance: 5,
    },
    {
      id: 12, title: '日本奈良时代佛教传播', start_year: 750,
      location_name: '日本奈良',
      latitude: '34.70', longitude: '135.80',
      summary: '日本奈良时代全面学习唐朝制度文化，鉴真东渡传法，东大寺竣工，佛教在日本落地生根。',
      civilization: '日本文明', source: '《续日本纪》', importance: 4,
    },
    {
      id: 13, title: '玛雅文明古典期末期', start_year: 750,
      location_name: '中美洲蒂卡尔',
      latitude: '17.50', longitude: '-89.50',
      summary: '玛雅城邦进入鼎盛晚期，蒂卡尔、帕伦克等建造雄伟金字塔神庙。9 世纪后神秘衰落。',
      civilization: '玛雅文明', source: '《玛雅研究》', importance: 3,
    },

    // === 公元 1420 年（文艺复兴与大航海前夕）===
    {
      id: 14, title: '郑和下西洋', start_year: 1405, end_year: 1433,
      location_name: '中国南京',
      latitude: '32.00', longitude: '119.00',
      summary: '明朝郑和七下西洋，远航至东非、红海，船队规模庞大，是世界航海史上的伟大壮举。',
      civilization: '中华文明', source: '《明实录》《星槎胜览》', importance: 5,
    },
    {
      id: 15, title: '文艺复兴早期', start_year: 1420,
      location_name: '意大利佛罗伦萨',
      latitude: '43.80', longitude: '11.30',
      summary: '布鲁内莱斯基开始建造佛罗伦萨大教堂穹顶，这一工程奇迹标志文艺复兴建筑黄金时代的开启。',
      civilization: '欧洲文明', source: '瓦萨里《艺苑名人传》', importance: 4,
    },
    {
      id: 16, title: '奥斯曼帝国扩张', start_year: 1420,
      location_name: '土耳其布尔萨',
      latitude: '41.00', longitude: '29.00',
      summary: '奥斯曼帝国横跨巴尔干与小亚细亚，穆拉德二世准备 1453 年攻占君士坦丁堡。',
      civilization: '伊斯兰文明', source: '《奥斯曼编年史》', importance: 4,
    },
    {
      id: 17, title: '印加帝国鼎盛', start_year: 1420,
      location_name: '秘鲁库斯科',
      latitude: '-13.50', longitude: '-71.50',
      summary: '印加帝国在瓦伊纳·卡帕克统治下达到鼎盛，控制安第斯山脉 4000 公里，人口约 1200 万。',
      civilization: '印加文明', source: '加西拉索·德拉维加《印加王室述评》', importance: 4,
    },
  ]

  return raw.map((r) => normalizeEvent(r as any))
}

function getMockPeriods(): HistoricalPeriod[] {
  return [
    { id: 1, name: '古典时代', start_year: -800, end_year: 500, description: '古希腊罗马文明时期，哲学艺术科学奠基' },
    { id: 2, name: '中世纪早期', start_year: 500, end_year: 1000, description: '欧洲黑暗时代、伊斯兰文明兴起、东亚唐朝' },
    { id: 3, name: '中世纪晚期', start_year: 1000, end_year: 1400, description: '十字军东征、蒙古帝国、宋朝文明' },
    { id: 4, name: '文艺复兴与大航海', start_year: 1400, end_year: 1700, description: '文艺复兴、地理大发现、全球贸易开端' },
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

// ============ Mock 历史区域 ============
// 后端 Seeder 已插入 10 条区域，mock 模式也复用这些数据结构
// 为避免后端依赖，直接把后端 geometry 复制一份
function getMockHistoricalRegions(): HistoricalRegion[] {
  return [
    {
      id: 1, name: '唐朝 (约公元 750 年)', region_type: 'political_territory',
      start_year: 750, end_year: 755, control_status: 'controlled', confidence_level: 'approximate',
      source_reference: '《中国大百科全书·历史卷》',
      notes: '公元 750 年安史之乱前的唐朝疆域（简化近似）。',
      display_color: '#d4a853', display_opacity: 0.35,
      geometry_type: 'Polygon',
      geometry: { type: 'Polygon', coordinates: [[
        [75,42],[100,45],[125,50],[140,35],[125,22],[98,22],[77,30],[75,42],
      ]] },
      civilization: { id: 1, name: '中华文明' }, political_entity: null,
    },
    {
      id: 2, name: '阿拔斯王朝 (约公元 750 年)', region_type: 'political_territory',
      start_year: 750, end_year: 1250, control_status: 'controlled', confidence_level: 'approximate',
      source_reference: 'Wikimedia Commons "Abbasid Caliphate"',
      notes: '公元 750 年阿拔斯王朝初期疆域（简化近似）。',
      display_color: '#8f5bb8', display_opacity: 0.35,
      geometry_type: 'Polygon',
      geometry: { type: 'Polygon', coordinates: [[
        [12,37],[17,32],[25,22],[35,28],[48,32],[62,28],[75,32],[75,37],[35,37],[25,37],[12,37],
      ]] },
      civilization: { id: 2, name: '伊斯兰文明' }, political_entity: null,
    },
    {
      id: 3, name: '拜占庭帝国 (约公元 750 年)', region_type: 'political_territory',
      start_year: 641, end_year: 1453, control_status: 'controlled', confidence_level: 'approximate',
      source_reference: '《牛津拜占庭史》',
      notes: '公元 750 年拜占庭疆域已大幅缩减（简化近似）。',
      display_color: '#3a78c2', display_opacity: 0.4,
      geometry_type: 'Polygon',
      geometry: { type: 'Polygon', coordinates: [[
        [18,41],[25,41],[33,42],[40,40],[41,35],[35,35],[28,38],[24,35],[20,38],[18,41],
      ]] },
      civilization: { id: 3, name: '拜占庭文明' }, political_entity: null,
    },
    {
      id: 4, name: '明朝 (约公元 1420 年)', region_type: 'political_territory',
      start_year: 1368, end_year: 1644, control_status: 'controlled', confidence_level: 'approximate',
      source_reference: '《明史》',
      notes: '公元 1420 年（永乐年间）明朝疆域（简化近似）。',
      display_color: '#d4a853', display_opacity: 0.38,
      geometry_type: 'Polygon',
      geometry: { type: 'Polygon', coordinates: [[
        [98,42],[115,45],[135,50],[140,38],[130,25],[110,18],[100,22],[98,32],[98,42],
      ]] },
      civilization: { id: 1, name: '中华文明' }, political_entity: null,
    },
    {
      id: 5, name: '奥斯曼帝国 (约公元 1420 年)', region_type: 'political_territory',
      start_year: 1300, end_year: 1922, control_status: 'controlled', confidence_level: 'approximate',
      source_reference: '《奥斯曼帝国史》',
      notes: '公元 1420 年奥斯曼尚未攻占君士坦丁堡（简化近似）。',
      display_color: '#8f5bb8', display_opacity: 0.4,
      geometry_type: 'Polygon',
      geometry: { type: 'Polygon', coordinates: [[
        [18,43],[22,45],[27,44],[33,42],[42,41],[45,38],[38,35],[32,34],[27,36],[22,35],[18,40],[18,43],
      ]] },
      civilization: { id: 2, name: '伊斯兰文明' }, political_entity: null,
    },
    {
      id: 6, name: '印加帝国 (约公元 1420 年)', region_type: 'political_territory',
      start_year: 1400, end_year: 1533, control_status: 'controlled', confidence_level: 'approximate',
      source_reference: '《印加文明》',
      notes: '公元 1420 年印加帝国沿安第斯山脉分布（简化近似）。',
      display_color: '#a87842', display_opacity: 0.4,
      geometry_type: 'Polygon',
      geometry: { type: 'Polygon', coordinates: [[
        [-79,-2],[-77,-8],[-75,-13],[-72,-18],[-68,-20],[-68,-15],[-72,-10],[-75,-6],[-79,-2],
      ]] },
      civilization: { id: 4, name: '印加文明' }, political_entity: null,
    },
    {
      id: 7, name: '古典希腊-波斯文明区 (公元前 500 年)', region_type: 'cultural_influence',
      start_year: -600, end_year: -400, control_status: 'influenced', confidence_level: 'approximate',
      source_reference: '《剑桥古代史》',
      notes: '标注为 cultural_influence（简化近似）。',
      display_color: '#7a7a7a', display_opacity: 0.25,
      geometry_type: 'Polygon',
      geometry: { type: 'Polygon', coordinates: [[
        [20,42],[25,42],[30,42],[40,42],[55,37],[60,32],[50,28],[45,30],[35,32],[27,35],[22,38],[20,42],
      ]] },
      civilization: null, political_entity: null,
    },
    {
      id: 8, name: '罗马帝国核心区 (公元 100 年)', region_type: 'political_territory',
      start_year: 27, end_year: 180, control_status: 'controlled', confidence_level: 'approximate',
      source_reference: '《罗马帝国史》',
      notes: '公元 100 年图拉真皇帝时期（简化近似）。',
      display_color: '#c85a54', display_opacity: 0.4,
      geometry_type: 'Polygon',
      geometry: { type: 'Polygon', coordinates: [[
        [-8,36],[5,43],[12,46],[22,45],[35,41],[40,35],[32,30],[25,25],[12,28],[5,35],[-8,36],
      ]] },
      civilization: { id: 5, name: '罗马文明' }, political_entity: null,
    },
    {
      id: 9, name: '印度文明影响范围 (约公元 750 年)', region_type: 'cultural_influence',
      start_year: 600, end_year: 900, control_status: 'influenced', confidence_level: 'approximate',
      source_reference: '《印度文明》',
      notes: '标注为 cultural_influence（简化近似）。',
      display_color: '#6ba86e', display_opacity: 0.25,
      geometry_type: 'Polygon',
      geometry: { type: 'Polygon', coordinates: [[
        [68,30],[74,32],[88,34],[98,28],[95,10],[80,8],[72,15],[68,30],
      ]] },
      civilization: { id: 6, name: '印度文明' }, political_entity: null,
    },
    {
      id: 10, name: '玛雅文明区域 (约公元 750 年)', region_type: 'cultural_influence',
      start_year: 300, end_year: 900, control_status: 'controlled', confidence_level: 'approximate',
      source_reference: '《玛雅文明》',
      notes: '公元 750 年玛雅城邦分布范围（简化近似）。',
      display_color: '#5d8a4c', display_opacity: 0.3,
      geometry_type: 'Polygon',
      geometry: { type: 'Polygon', coordinates: [[
        [-92,16],[-87,18],[-82,21],[-78,19],[-78,15],[-84,14],[-90,15],[-92,16],
      ]] },
      civilization: { id: 7, name: '玛雅文明' }, political_entity: null,
    },
  ]
}

