export interface User {
  id: number | string
  name: string
  email: string
  email_verified: boolean
  two_factor_enabled?: boolean
}

export interface Service {
  id: number
  provider: string
  provider_resource_id: string
  status: string
  created_at: string
}

export interface ProductPrice {
  currency_id: number
  monthly: string | null
  quarterly: string | null
  semiannually: string | null
  annually: string | null
  biennially: string | null
  triennially: string | null
}

export interface CatalogProduct {
  id: number
  name: string
  description: string
  group: string | null
  pricing: ProductPrice[]
}

export interface CatalogCurrency {
  id: number
  code: string
  prefix: string
  suffix: string
  is_default: boolean
}

export class ApiError extends Error {
  readonly status: number

  constructor(message: string, status: number) {
    super(message)
    this.name = 'ApiError'
    this.status = status
  }
}

let csrfToken: string | null = null
const sessionRotatingAuthPaths = new Set([
  '/api/auth/login',
  '/api/auth/register',
  '/api/auth/two-factor/challenge',
])

async function getCsrfToken(): Promise<string> {
  const response = await fetch('/api/auth/csrf', {
    credentials: 'include',
    headers: { Accept: 'application/json' },
  })
  const payload = (await response.json()) as { csrf_token?: unknown; message?: string }
  if (!response.ok || typeof payload.csrf_token !== 'string') {
    throw new ApiError(payload.message ?? 'Unable to start a secure session.', response.status)
  }
  csrfToken = payload.csrf_token
  return csrfToken
}

export async function apiRequest<T>(
  path: string,
  options: RequestInit = {},
): Promise<T> {
  const method = (options.method ?? 'GET').toUpperCase()
  const headers = new Headers(options.headers)
  headers.set('Accept', 'application/json')
  if (options.body !== undefined && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json')
  }

  if (method !== 'GET' && method !== 'HEAD' && method !== 'OPTIONS') {
    headers.set('X-CSRF-TOKEN', csrfToken ?? await getCsrfToken())
  }

  const canRetry = options.body === undefined || typeof options.body === 'string'
  const sendRequest = () => fetch(path, {
    ...options,
    method,
    headers,
    credentials: 'include',
  })
  let response = await sendRequest()
  if (method !== 'GET' && method !== 'HEAD' && method !== 'OPTIONS'
    && response.status === 419 && canRetry) {
    csrfToken = null
    headers.set('X-CSRF-TOKEN', await getCsrfToken())
    response = await sendRequest()
  }

  const payload = (await response.json()) as T & { message?: string }
  if (!response.ok) {
    throw new ApiError(payload.message ?? `Request failed (${response.status}).`, response.status)
  }

  if (path === '/api/auth/logout' || sessionRotatingAuthPaths.has(path)) csrfToken = null
  return payload
}
