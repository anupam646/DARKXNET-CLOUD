import { beforeEach, describe, expect, it, vi } from 'vitest'

describe('apiRequest', () => {
  beforeEach(() => {
    vi.resetModules()
  })

  it('obtains a session CSRF token before sending authenticated mutations', async () => {
    const fetchMock = vi.fn()
      .mockResolvedValueOnce(new Response(JSON.stringify({ csrf_token: 'csrf-test-token' }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ user: { id: 8 } }), {
        status: 201,
        headers: { 'Content-Type': 'application/json' },
      }))
    vi.stubGlobal('fetch', fetchMock)
    const { apiRequest } = await import('../src/api')

    await expect(apiRequest('/api/auth/register', {
      method: 'POST',
      body: JSON.stringify({ email: 'customer@example.test' }),
    })).resolves.toEqual({ user: { id: 8 } })

    expect(fetchMock).toHaveBeenNthCalledWith(1, '/api/auth/csrf', expect.objectContaining({
      credentials: 'include',
    }))
    const mutation = fetchMock.mock.calls[1]
    expect(mutation[0]).toBe('/api/auth/register')
    expect(mutation[1].credentials).toBe('include')
    expect(new Headers(mutation[1].headers).get('X-CSRF-TOKEN')).toBe('csrf-test-token')
  })

  it.each([
    '/api/auth/login',
    '/api/auth/register',
    '/api/auth/two-factor/challenge',
  ])('refreshes the CSRF token after %s regenerates the session', async (authPath) => {
    const fetchMock = vi.fn()
      .mockResolvedValueOnce(new Response(JSON.stringify({ csrf_token: 'csrf-before-auth' }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ user: { id: 8 } }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ csrf_token: 'csrf-after-auth' }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ message: 'Signed out.' }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }))
    vi.stubGlobal('fetch', fetchMock)
    const { apiRequest } = await import('../src/api')

    await apiRequest(authPath, { method: 'POST', body: '{}' })
    await apiRequest('/api/auth/logout', { method: 'POST', body: '{}' })

    expect(fetchMock).toHaveBeenCalledTimes(4)
    expect(fetchMock.mock.calls[2][0]).toBe('/api/auth/csrf')
    expect(new Headers(fetchMock.mock.calls[3][1].headers).get('X-CSRF-TOKEN'))
      .toBe('csrf-after-auth')
  })

  it('refreshes an expired session CSRF token and retries a replayable mutation once', async () => {
    const fetchMock = vi.fn()
      .mockResolvedValueOnce(new Response(JSON.stringify({ csrf_token: 'csrf-before-expiry' }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ message: 'CSRF token mismatch.' }), {
        status: 419,
        headers: { 'Content-Type': 'application/json' },
      }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ csrf_token: 'csrf-after-expiry' }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ message: 'Signed out.' }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }))
    vi.stubGlobal('fetch', fetchMock)
    const { apiRequest } = await import('../src/api')

    await expect(apiRequest('/api/auth/logout', { method: 'POST', body: '{}' }))
      .resolves.toEqual({ message: 'Signed out.' })

    expect(fetchMock).toHaveBeenCalledTimes(4)
    expect(fetchMock.mock.calls[2][0]).toBe('/api/auth/csrf')
    expect(new Headers(fetchMock.mock.calls[3][1].headers).get('X-CSRF-TOKEN'))
      .toBe('csrf-after-expiry')
  })

  it('surfaces provider and server errors instead of returning success-shaped data', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(
      JSON.stringify({ status: 'unavailable', message: 'The billing catalogue is not configured.' }),
      { status: 503, headers: { 'Content-Type': 'application/json' } },
    )))
    const { ApiError, apiRequest } = await import('../src/api')

    await expect(apiRequest('/api/catalog')).rejects.toMatchObject({
      name: 'ApiError',
      message: 'The billing catalogue is not configured.',
      status: 503,
    } satisfies Partial<InstanceType<typeof ApiError>>)
  })
})
