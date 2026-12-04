import { createRouter, createWebHistory } from 'vue-router'
import type { RouteRecordRaw } from 'vue-router'

/**
 * 前端路由配置
 */
const routes: RouteRecordRaw[] = [
  {
    path: '/',
    name: 'home',
    component: () => import('@/views/HomeView.vue'),
    meta: { title: '历史时空探索' },
  },
  {
    path: '/event/:id',
    name: 'event-detail',
    component: () => import('@/views/EventDetailView.vue'),
    meta: { title: '历史事件' },
    props: true,
  },
  {
    path: '/person/:id',
    name: 'person-detail',
    component: () => import('@/views/PersonDetailView.vue'),
    meta: { title: '历史人物' },
    props: true,
  },
  {
    path: '/work/:id',
    name: 'work-detail',
    component: () => import('@/views/WorkDetailView.vue'),
    meta: { title: '历史作品' },
    props: true,
  },
  {
    path: '/place/:id',
    name: 'place-detail',
    component: () => import('@/views/PlaceDetailView.vue'),
    meta: { title: '历史地点' },
    props: true,
  },
  {
    path: '/route/:id',
    name: 'route-detail',
    component: () => import('@/views/RouteDetailView.vue'),
    meta: { title: '历史路线' },
    props: true,
  },
  {
    path: '/graph/:type/:id',
    name: 'knowledge-graph',
    component: () => import('@/views/KnowledgeGraphView.vue'),
    meta: { title: '知识图谱' },
    props: true,
  },
  {
    path: '/scene/:id',
    name: 'scene',
    component: () => import('@/views/SceneView.vue'),
    meta: { title: '历史场景', fullscreen: true },
    props: true,
  },
  {
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    component: () => import('@/views/NotFoundView.vue'),
    meta: { title: '页面未找到' },
  },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior() {
    return { top: 0 }
  },
})

// 路由守卫：设置页面标题
router.beforeEach((to, _from, next) => {
  const title = to.meta.title || 'History Atlas'
  document.title = `${title} | History Atlas`
  next()
})

export default router
