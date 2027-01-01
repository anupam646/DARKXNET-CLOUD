import { useEffect, useMemo, useState, type FormEvent } from 'react'
import {
  ApiError,
  apiRequest,
  type CatalogCurrency,
  type CatalogProduct,
  type Service,
  type User,
} from './api'
import './App.css'

type Page = 'overview' | 'services' | 'billing' | 'support' | 'account'
type AuthMode = 'login' | 'register' | 'challenge'
type ApiStatus = 'checking' | 'reachable' | 'unavailable'
type ProviderConfiguration = Partial<Record<'pnlcs' | 'coolify' | 'pelican', { enabled: boolean }>>
const currentYear = new Date().getFullYear()

const navigation: { id: Page; label: string; icon: string }[] = [
  { id: 'overview', label: 'Overview', icon: '◈' },
  { id: 'services', label: 'My services', icon: '▦' },
  { id: 'billing', label: 'Billing', icon: '◷' },
  { id: 'support', label: 'Support', icon: '⌁' },
  { id: 'account', label: 'Account settings', icon: '⚙' },
]

function messageFrom(error: unknown): string {
  return error instanceof Error ? error.message : 'Something went wrong. Please try again.'
}

function providerConfigurationLabel(provider: { enabled: boolean } | undefined): string {
  if (!provider) return 'Unknown'
  return provider.enabled ? 'Enabled by configuration' : 'Disabled by configuration'
}

function formatPrice(value: string | null, currency: CatalogCurrency | undefined) {
  if (value === null || value === undefined) return 'Contact us'
  return `${currency?.prefix ?? ''}${value}${currency?.suffix ? ` ${currency.suffix}` : ''}`
}

function App() {
  const [user, setUser] = useState<User | null>(null)
  const [authLoading, setAuthLoading] = useState(true)
  const [catalog, setCatalog] = useState<CatalogProduct[]>([])
  const [currencies, setCurrencies] = useState<CatalogCurrency[]>([])
  const [catalogMessage, setCatalogMessage] = useState('')
  const [services, setServices] = useState<Service[]>([])
  const [serviceMessage, setServiceMessage] = useState('')
  const [page, setPage] = useState<Page>('overview')
  const [authMode, setAuthMode] = useState<AuthMode | null>(null)
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const [apiStatus, setApiStatus] = useState<ApiStatus>('checking')
  const [providerConfiguration, setProviderConfiguration] = useState<ProviderConfiguration | null>(null)

  useEffect(() => {
    void apiRequest<{ status?: string; providers?: ProviderConfiguration }>('/api/health')
      .then(({ status, providers }) => {
        setApiStatus(status === 'ok' ? 'reachable' : 'unavailable')
        setProviderConfiguration(providers ?? null)
      })
      .catch(() => {
        setApiStatus('unavailable')
        setProviderConfiguration(null)
      })

    void apiRequest<{ user: User }>('/api/auth/me')
      .then(({ user: current }) => {
        setUser(current)
        if (!current.email_verified) setServiceMessage('Verify your email address to access services.')
      })
      .catch((error: unknown) => {
        if (!(error instanceof ApiError && error.status === 401)) {
          setNotice(messageFrom(error))
        }
      })
      .finally(() => setAuthLoading(false))

    void apiRequest<{ data: CatalogProduct[]; currencies: CatalogCurrency[] }>('/api/catalog')
      .then(({ data, currencies: availableCurrencies }) => {
        setCatalog(data)
        setCurrencies(availableCurrencies)
      })
      .catch((error: unknown) => setCatalogMessage(messageFrom(error)))
  }, [])

  useEffect(() => {
    if (!user?.email_verified) return

    void apiRequest<{ data: Service[] }>('/api/services')
      .then(({ data }) => {
        setServices(data)
        setServiceMessage('')
      })
      .catch((error: unknown) => setServiceMessage(messageFrom(error)))
  }, [user])

  const activeCount = useMemo(
    () => services.filter((service) => service.status.toLowerCase() === 'active').length,
    [services],
  )

  async function submitAuth(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setBusy(true)
    setNotice('')
    const form = new FormData(event.currentTarget)
    const body: Record<string, string> = {
      email: String(form.get('email') ?? ''),
      password: String(form.get('password') ?? ''),
    }
    if (authMode === 'register') {
      body.name = String(form.get('name') ?? '')
      body.password_confirmation = String(form.get('password_confirmation') ?? '')
    }

    try {
      const response = authMode === 'challenge'
        ? await apiRequest<{ user: User }>(
            '/api/auth/two-factor/challenge',
            { method: 'POST', body: JSON.stringify({ code: body.password }) },
          )
        : await apiRequest<{ user: User; two_factor_required?: boolean }>(
        `/api/auth/${authMode === 'register' ? 'register' : 'login'}`,
        { method: 'POST', body: JSON.stringify(body) },
      )
      if ('two_factor_required' in response && response.two_factor_required) {
        setAuthMode('challenge')
        setNotice('Enter the 6-digit authenticator code or recovery code.')
        setBusy(false)
        return
      }
      const authenticated = response.user
      setUser(authenticated)
      setServiceMessage(authenticated.email_verified ? '' : 'Verify your email address to access services.')
      setAuthMode(null)
      setPage('overview')
      setNotice(authenticated.email_verified ? 'Welcome back.' : 'Account created. Verify your email to access services.')
    } catch (error) {
      setNotice(messageFrom(error))
    } finally {
      setBusy(false)
    }
  }

  async function signOut() {
    setBusy(true)
    setNotice('')
    try {
      await apiRequest<{ message: string }>('/api/auth/logout', { method: 'POST' })
      setUser(null)
      setServices([])
      setServiceMessage('')
      setPage('overview')
      setNotice('You have been signed out.')
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) {
        setUser(null)
        setServices([])
        setServiceMessage('')
        setPage('overview')
        setNotice('Your session expired. Please sign in again.')
      } else {
        setNotice(messageFrom(error))
      }
    } finally {
      setBusy(false)
    }
  }

  async function resendVerification() {
    setBusy(true)
    try {
      const result = await apiRequest<{ message: string }>('/api/auth/email/verification-notification', {
        method: 'POST',
      })
      setNotice(result.message)
    } catch (error) {
      setNotice(messageFrom(error))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="app-shell">
      <header className="topbar">
        <a className="brand" href="#" onClick={() => setPage('overview')} aria-label="DARKXNET CLOUD home">
          <span className="brand-mark">D</span>
          <span>DARKXNET <b>CLOUD</b></span>
        </a>
        <nav className="top-links" aria-label="Main navigation">
          <a href="#hosting" onClick={() => setPage('overview')}>Hosting</a>
          <a href="#platform">Platform</a>
          <a href="#support" onClick={() => setPage('support')}>Support</a>
        </nav>
        <div className="top-actions">
          {user ? (
            <>
              <button className="user-chip" onClick={() => setPage('account')} title="Account settings">
                <span className="avatar">{user.name.slice(0, 1).toUpperCase()}</span>
                <span>{user.name}</span>
              </button>
              <button className="button button-quiet" onClick={() => void signOut()} disabled={busy}>Sign out</button>
            </>
          ) : (
            <>
              <button className="button button-quiet" onClick={() => setAuthMode('login')}>Sign in</button>
              <button className="button button-primary small" onClick={() => setAuthMode('register')}>Create account <span>↗</span></button>
            </>
          )}
        </div>
      </header>

      {notice && <div className="notice" role="status">{notice}<button onClick={() => setNotice('')} aria-label="Dismiss message">×</button></div>}

      {user ? (
        <div className="workspace">
          <aside className="sidebar">
            <div className="side-label">WORKSPACE</div>
            {navigation.map((item) => (
              <button
                key={item.id}
                className={`side-link ${page === item.id ? 'selected' : ''}`}
                onClick={() => setPage(item.id)}
              >
                <span className="side-icon">{item.icon}</span>{item.label}
              </button>
            ))}
            <div className="sidebar-bottom">
              <span className={`online-dot ${apiStatus}`} />
              <span>Integration API</span>
              <span className="status-text">
                {apiStatus === 'checking' ? 'Checking' : apiStatus === 'reachable' ? 'Reachable' : 'Unavailable'}
              </span>
            </div>
          </aside>
          <main className="workspace-main">
            {page === 'overview' && (
              <Dashboard
                user={user}
                services={services}
                activeCount={activeCount}
                serviceMessage={serviceMessage}
                providerConfiguration={providerConfiguration}
                onNavigate={setPage}
                loading={authLoading}
              />
            )}
            {page === 'services' && (
              <ServicesPage services={services} message={serviceMessage} onNavigate={setPage} />
            )}
            {page === 'billing' && <PendingPage title="Billing" description="Invoices and payment status will appear here when the verified billing workflow is connected." />}
            {page === 'support' && <PendingPage title="Support" description="Support tickets are not connected yet. No ticket is being created by this screen." />}
            {page === 'account' && (
              <AccountPage user={user} onResend={resendVerification} busy={busy} />
            )}
          </main>
        </div>
      ) : (
        <Landing
          catalog={catalog}
          currencies={currencies}
          catalogMessage={catalogMessage}
          onSignIn={() => setAuthMode('login')}
          onRegister={() => setAuthMode('register')}
        />
      )}

      {authMode && (
        <div className="modal-backdrop" role="presentation" onMouseDown={(event) => {
          if (event.target === event.currentTarget) setAuthMode(null)
        }}>
          <section className="auth-card" role="dialog" aria-modal="true" aria-labelledby="auth-title">
            <button className="modal-close" onClick={() => setAuthMode(null)} aria-label="Close">×</button>
            <div className="eyebrow"><span className="glow-dot" /> SECURE CUSTOMER ACCESS</div>
            <h2 id="auth-title">{authMode === 'login' ? 'Welcome back.' : authMode === 'challenge' ? 'Verify your account.' : 'Create your account.'}</h2>
            <p className="muted">{authMode === 'login' ? 'Sign in to manage your DARKXNET services.' : authMode === 'challenge' ? 'Enter your authenticator or recovery code.' : 'One account for your hosting services.'}</p>
            <form className="auth-form" onSubmit={(event) => void submitAuth(event)}>
              {authMode === 'register' && (
                <label>Full name<input name="name" autoComplete="name" required maxLength={120} /></label>
              )}
              {authMode !== 'challenge' && <label>Email address<input name="email" type="email" autoComplete="email" required maxLength={255} /></label>}
              {authMode === 'challenge'
                ? <label>Authenticator or recovery code<input name="password" autoComplete="one-time-code" required maxLength={12} /></label>
                : <label>Password<input name="password" type="password" autoComplete={authMode === 'login' ? 'current-password' : 'new-password'} required minLength={authMode === 'register' ? 12 : 1} /></label>}
              {authMode === 'register' && (
                <label>Confirm password<input name="password_confirmation" type="password" autoComplete="new-password" required minLength={12} /></label>
              )}
              <button className="button button-primary auth-submit" disabled={busy}>
                {busy ? 'Please wait…' : authMode === 'login' ? 'Sign in securely' : authMode === 'challenge' ? 'Verify and continue' : 'Create account'} <span>→</span>
              </button>
            </form>
            <p className="auth-switch">
              {authMode === 'challenge' ? 'Your challenge has expired?' : authMode === 'login' ? 'New to DARKXNET?' : 'Already have an account?'}
              {' '}
              {authMode === 'challenge'
                ? <button onClick={() => setAuthMode('login')}>Sign in again</button>
                : <button onClick={() => setAuthMode(authMode === 'login' ? 'register' : 'login')}>{authMode === 'login' ? 'Create account' : 'Sign in'}</button>}
            </p>
          </section>
        </div>
      )}
      <footer className="footer"><span>© {currentYear} DARKXNET CLOUD</span><span>Independent hosting platform · Not affiliated with upstream projects</span></footer>
    </div>
  )
}

function Landing({
  catalog,
  currencies,
  catalogMessage,
  onSignIn,
  onRegister,
}: {
  catalog: CatalogProduct[]
  currencies: CatalogCurrency[]
  catalogMessage: string
  onSignIn: () => void
  onRegister: () => void
}) {
  return (
    <main>
      <section className="hero-section">
        <div className="hero-copy">
          <div className="eyebrow"><span className="glow-dot" /> CLOUD INFRASTRUCTURE, SIMPLIFIED</div>
          <h1>Build without<br />the <span>boundaries.</span></h1>
          <p>Deploy websites, game servers and bots from one secure place. Your infrastructure, made easier to manage.</p>
          <div className="hero-actions">
            <button className="button button-primary" onClick={onRegister}>Explore hosting <span>↗</span></button>
            <button className="button button-outline" onClick={onSignIn}>Customer sign in</button>
          </div>
          <div className="trust-line"><span className="trust-icon">✓</span> Secure account access <i /> Transparent service status <i /> No hidden provisioning
          </div>
        </div>
        <div className="hero-visual" aria-label="Infrastructure overview">
          <div className="orbit orbit-one" /><div className="orbit orbit-two" />
          <div className="core-card">
            <div className="core-top"><span className="brand-mark">D</span><span className="core-live"><i /> CONTROL PLANE</span></div>
            <div className="core-title">Your cloud,<br /><b>in sync.</b></div>
            <div className="core-lines"><span /><span /><span /></div>
            <div className="core-stats"><div><b>01</b><small>ACCOUNT</small></div><div><b>03</b><small>ENGINES</small></div><div><b>24/7</b><small>OVERVIEW</small></div></div>
          </div>
          <div className="float-tag tag-web"><span>⌘</span> WEB APPS <b>↗</b></div>
          <div className="float-tag tag-game"><span>▣</span> GAME SERVERS <b>↗</b></div>
          <div className="visual-glow" />
        </div>
      </section>

      <section className="platform-section" id="platform">
        <div className="section-heading">
          <div><div className="eyebrow">ONE PLATFORM, MORE POSSIBILITIES</div><h2>Everything you run.<br /><span>One clear view.</span></h2></div>
          <p>From the first deployment to the next big update, keep your hosting essentials together.</p>
        </div>
        <div className="platform-grid">
          <article className="platform-card"><div className="platform-icon cyan">⌘</div><span className="card-kicker">APPLICATION HOSTING</span><h3>Websites & apps</h3><p>Bring your application workflows together with deployment health and service visibility.</p><span className="card-arrow">↗</span></article>
          <article className="platform-card"><div className="platform-icon purple">▣</div><span className="card-kicker">GAME & BOT HOSTING</span><h3>Servers that scale</h3><p>Keep game and bot services organized with a single customer account.</p><span className="card-arrow">↗</span></article>
          <article className="platform-card"><div className="platform-icon blue">◷</div><span className="card-kicker">CUSTOMER CONTROL</span><h3>Less complexity</h3><p>One place for your account and the service information currently connected.</p><span className="card-arrow">↗</span></article>
        </div>
      </section>

      <section className="catalog-section" id="hosting">
        <div className="section-heading catalog-heading">
          <div><div className="eyebrow">HOSTING CATALOG</div><h2>Find your next <span>home.</span></h2></div>
          <p>Plans are loaded from the connected billing catalog. Checkout is enabled only after a verified order workflow is available.</p>
        </div>
        {catalogMessage ? (
          <div className="catalog-status"><span className="status-pulse" /> Catalog currently unavailable <small>{catalogMessage}</small></div>
        ) : catalog.length ? (
          <div className="catalog-grid">
            {catalog.slice(0, 6).map((product) => {
              const price = product.pricing.find((item) =>
                currencies.find((currency) => currency.id === item.currency_id)?.is_default,
              ) ?? product.pricing[0]
              const currency = currencies.find((item) => item.id === price?.currency_id)
              return <article className="plan-card" key={product.id}>
                <span className="card-kicker">{product.group ?? 'DARKXNET HOSTING'}</span>
                <h3>{product.name}</h3>
                <p>{product.description || 'A hosting plan from our connected catalog.'}</p>
                <div className="plan-price">{formatPrice(price?.monthly ?? null, currency)}<small> / month</small></div>
                <button className="button button-outline" disabled title="Order API integration is pending">Ordering unavailable</button>
              </article>
            })}
          </div>
        ) : <div className="catalog-status"><span className="status-pulse" /> No published plans are available right now.</div>}
      </section>
    </main>
  )
}

function Dashboard({
  user,
  services,
  activeCount,
  serviceMessage,
  providerConfiguration,
  onNavigate,
  loading,
}: {
  user: User
  services: Service[]
  activeCount: number
  serviceMessage: string
  providerConfiguration: ProviderConfiguration | null
  onNavigate: (page: Page) => void
  loading: boolean
}) {
  return (
    <>
      <div className="page-heading">
        <div><div className="eyebrow">CUSTOMER WORKSPACE</div><h1>Good to see you, <span>{user.name.split(' ')[0]}.</span></h1><p>Your hosting at a glance.</p></div>
        <span className="date-pill"><i /> ACCOUNT {String(user.id).padStart(4, '0')}</span>
      </div>
      {!user.email_verified && <div className="verification-banner"><span>!</span><div><b>Verify your email address</b><small>Service access remains locked until your account is verified.</small></div></div>}
      <div className="metric-grid">
        <Metric label="TOTAL SERVICES" value={loading ? '—' : String(services.length).padStart(2, '0')} note="Mapped to your account" accent="cyan" icon="▦" />
        <Metric label="ACTIVE SERVICES" value={loading ? '—' : String(activeCount).padStart(2, '0')} note="Provider-confirmed status" accent="green" icon="✓" />
        <Metric label="BILLING STATUS" value="Pending" note="Billing workflows not connected" accent="purple" icon="◷" />
      </div>
      <section className="panel services-panel">
        <div className="panel-heading"><div><div className="eyebrow">YOUR INFRASTRUCTURE</div><h2>Recent services</h2></div><button className="text-button" onClick={() => onNavigate('services')}>View all <span>→</span></button></div>
        {serviceMessage ? <div className="empty-state"><span className="empty-icon">◈</span><b>Services unavailable</b><p>{serviceMessage}</p></div> : services.length ? (
          <div className="service-list">{services.slice(0, 5).map((service) => <ServiceRow key={service.id} service={service} />)}</div>
        ) : <div className="empty-state"><span className="empty-icon">◈</span><b>No services connected yet</b><p>Services appear here only after a provider confirms provisioning.</p><button className="text-button" onClick={() => onNavigate('overview')}>Explore the catalog <span>→</span></button></div>}
      </section>
      <div className="lower-grid">
        <section className="panel quick-panel"><div className="eyebrow">QUICK ACCESS</div><h2>What would you like to do?</h2><button onClick={() => onNavigate('services')}><span className="quick-icon cyan">▦</span><span><b>Manage services</b><small>View connected hosting</small></span><i>→</i></button><button onClick={() => onNavigate('billing')}><span className="quick-icon purple">◷</span><span><b>View billing</b><small>Invoices and payment status</small></span><i>→</i></button></section>
        <section className="panel status-panel"><div className="eyebrow">PLATFORM STATUS</div><h2>Provider configuration</h2><ProviderStatus name="PNLCS billing" state={providerConfigurationLabel(providerConfiguration?.pnlcs)} /><ProviderStatus name="Coolify applications" state={providerConfigurationLabel(providerConfiguration?.coolify)} /><ProviderStatus name="Pelican servers" state={providerConfigurationLabel(providerConfiguration?.pelican)} /><p className="fine-print">Enabled reflects configuration only, not provider reachability. Credentials and internal API details are never sent to this page.</p></section>
      </div>
    </>
  )
}

function ServicesPage({ services, message, onNavigate }: { services: Service[]; message: string; onNavigate: (page: Page) => void }) {
  return <section className="panel full-page-panel">
    <div className="page-heading compact"><div><div className="eyebrow">YOUR INFRASTRUCTURE</div><h1>My services</h1><p>Only services mapped to your account are shown.</p></div></div>
    {message ? <div className="empty-state"><b>Services unavailable</b><p>{message}</p></div> : services.length ? <div className="service-list">{services.map((service) => <ServiceRow key={service.id} service={service} />)}</div> : <div className="empty-state"><b>No services yet</b><p>Provisioning is not enabled until billing and provider write workflows are verified.</p><button className="text-button" onClick={() => onNavigate('overview')}>Back to overview <span>→</span></button></div>}
  </section>
}

function ServiceRow({ service }: { service: Service }) {
  return <div className="service-row">
    <div className={`service-icon ${service.provider === 'coolify' ? 'cyan' : 'purple'}`}>{service.provider === 'coolify' ? '⌘' : '▣'}</div>
    <div className="service-name"><b>Service #{service.id}</b><small>{service.provider} · {service.provider_resource_id}</small></div>
    <span className={`service-state ${service.status.toLowerCase() === 'active' ? 'active' : ''}`}><i />{service.status}</span>
    <span className="service-date">{new Date(service.created_at).toLocaleDateString()}</span>
  </div>
}

function Metric({ label, value, note, accent, icon }: { label: string; value: string; note: string; accent: string; icon: string }) {
  return <article className={`metric-card ${accent}`}><div className="metric-top"><span>{label}</span><b>{icon}</b></div><strong>{value}</strong><small>{note}</small></article>
}

function ProviderStatus({ name, state }: { name: string; state: string }) {
  return <div className="provider-row"><span>{name}</span><small>{state}</small></div>
}

function PendingPage({ title, description }: { title: string; description: string }) {
  return <section className="panel full-page-panel pending-page"><div className="eyebrow">CUSTOMER WORKSPACE</div><h1>{title}</h1><div className="pending-box"><span className="pending-icon">◷</span><b>Not connected yet</b><p>{description}</p><small>This section will become available when its server-side API and authorization workflow are implemented.</small></div></section>
}

function AccountPage({ user, onResend, busy }: { user: User; onResend: () => void; busy: boolean }) {
  return <section className="panel full-page-panel account-page">
    <div className="eyebrow">CUSTOMER WORKSPACE</div><h1>Account settings</h1><p className="muted">Your DARKXNET account identity.</p>
    <div className="account-fields"><div><small>FULL NAME</small><b>{user.name}</b></div><div><small>EMAIL ADDRESS</small><b>{user.email}</b></div><div><small>EMAIL VERIFICATION</small><b className={user.email_verified ? 'verified' : 'unverified'}>{user.email_verified ? 'Verified' : 'Not verified'}</b></div><div><small>TWO-FACTOR AUTHENTICATION</small><b className={user.two_factor_enabled ? 'verified' : 'unverified'}>{user.two_factor_enabled ? 'Enabled' : 'Not enabled'}</b></div></div>
    {!user.email_verified && <button className="button button-outline" onClick={onResend} disabled={busy}>Resend verification link</button>}
    <div className="pending-box account-pending"><b>Profile changes and password management</b><p>These controls are not connected in the customer UI yet.</p></div>
  </section>
}

export default App
