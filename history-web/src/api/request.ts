import axios from 'axios'
import { ElMessage } from 'element-plus'

/**
 * 统一的 API 请求封装
 * 所有请求通过此实例发送，自动处理基础 URL、错误提示等
 */
const request = axios.create({
  baseURL: '/api', // 通过 Vite proxy 代理到 Laravel 后端
  timeout: 15000,
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  },
})

// 请求拦截器
request.interceptors.request.use(
  (config) => {
    // 后续可在此添加 token 等认证信息
    return config
  },
  (error) => {
    return Promise.reject(error)
  },
)

// 响应拦截器
request.interceptors.response.use(
  (response) => {
    // Laravel API 统一返回格式处理
    // 如果后端返回 { code, message, data } 格式，在这里解包
    const data = response.data
    if (data && typeof data === 'object' && 'code' in data) {
      if (data.code !== 0 && data.code !== 200) {
        ElMessage.error(data.message || '请求失败')
        return Promise.reject(new Error(data.message || '请求失败'))
      }
      return data.data ?? data
    }
    return data
  },
  (error) => {
    const status = error.response?.status
    const message = error.response?.data?.message || error.message

    if (status === 401) {
      ElMessage.error('未授权，请重新登录')
    } else if (status === 404) {
      // 404 不一定是错误（比如查询空数据），只做警告
      console.warn('API 404:', error.config?.url)
    } else if (status >= 500) {
      ElMessage.error(`服务器错误 (${status})`)
    } else {
      ElMessage.error(message || '请求失败')
    }

    return Promise.reject(error)
  },
)

export default request
