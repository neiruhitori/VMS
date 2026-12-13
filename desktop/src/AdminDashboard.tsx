import { useEffect, useState } from 'react'
import { api } from './lib/api'
import type { DashboardUser } from './types'
import ProfileSettings from './ProfileSettings'
import MenuManagement from './MenuManagement'
import UserManagement from './UserManagement'

type Props = {
  user: DashboardUser
  backendReady: boolean
  onLogout: () => void
  onAccountDeleted: () => void
  onUserUpdated: (user: DashboardUser) => void
  onActivationRequired: (email: string, resendAfter: number, message: string, userId: string, statusToken: string) => Promise<void>
}

type Page = string
type DashboardStats = {
  total: number
  active: number
  pending_email_verification: number
}

function DashboardHome({ user }: { user: DashboardUser }) {
  const canViewUsers = user.roles?.some((role) => role.slug === 'super-administrator') ?? false
  const [stats, setStats] = useState<DashboardStats | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    if (!canViewUsers) return

    let active = true
    api.get<DashboardStats>('/api/admin/users/stats')
      .then(({ data }) => {
        if (active) setStats(data)
      })
      .catch(() => {
        if (active) setError('Ringkasan pengguna tidak dapat dimuat.')
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [canViewUsers])

  return (
    <div className="container-fluid">
      <div className="row">
        <div className="col-12">
          <div className="vms-welcome-card">
            <div>
              <p className="vms-eyebrow">Ringkasan sistem</p>
              <h2>Selamat datang, {user.name}</h2>
              <p>Kelola pengguna dan informasi akun Village Management System Anda.</p>
            </div>
            <div className="vms-welcome-icon"><i className="fas fa-landmark" /></div>
          </div>
        </div>
      </div>

      {canViewUsers && (
        <div className="row">
          {[
            { label: 'Total Pengguna', value: stats?.total, icon: 'fa-users', color: 'bg-info' },
            { label: 'Akun Aktif', value: stats?.active, icon: 'fa-user-check', color: 'bg-success' },
            { label: 'Menunggu Aktivasi', value: stats?.pending_email_verification, icon: 'fa-envelope-open-text', color: 'bg-warning' },
          ].map((item) => (
            <div className="col-lg-4 col-12" key={item.label}>
              <div className={`small-box ${item.color}`}>
                <div className="inner">
                  <h3>{loading ? '…' : (item.value ?? '—')}</h3>
                  <p>{item.label}</p>
                </div>
                <div className="icon"><i className={`fas ${item.icon}`} /></div>
              </div>
            </div>
          ))}
          {error && <div className="col-12"><div className="alert alert-warning">{error}</div></div>}
        </div>
      )}

      <div className="card">
        <div className="card-header">
          <h3 className="card-title"><i className="fas fa-info-circle mr-2 text-primary" />Akun Anda</h3>
        </div>
        <div className="card-body">
          <dl className="row mb-0">
            <dt className="col-sm-3">Nama pengguna</dt>
            <dd className="col-sm-9">@{user.username}</dd>
            <dt className="col-sm-3">Email</dt>
            <dd className="col-sm-9">{user.email}</dd>
            <dt className="col-sm-3">Jabatan</dt>
            <dd className="col-sm-9">{user.roles?.map((role) => role.name).join(', ') || 'Belum ada jabatan'}</dd>
          </dl>
        </div>
      </div>
    </div>
  )
}

function AdminDashboard({ user, backendReady, onLogout, onAccountDeleted, onUserUpdated, onActivationRequired }: Props) {
  const isSuperAdministrator = user.roles?.some((role) => role.slug === 'super-administrator') ?? false
  const menuEntries = user.menus ?? []
  const dashboardMenu = menuEntries.find((menu) => menu.slug === 'dashboard')
  const administrativeMenus = isSuperAdministrator
    ? menuEntries.filter((menu) => ['users', 'menus'].includes(menu.slug))
    : []
  const otherMenus = menuEntries.filter((menu) => !['dashboard', 'users', 'menus'].includes(menu.slug))
  const canAccessUsers = isSuperAdministrator
  const initialPage = menuEntries.find((menu) => menu.slug === 'dashboard')?.slug ?? menuEntries[0]?.slug ?? 'dashboard'
  const [page, setPage] = useState<Page>(initialPage)
  const [sidebarCollapsed, setSidebarCollapsed] = useState(false)
  const [sidebarOpen, setSidebarOpen] = useState(false)
  const [profileMenuOpen, setProfileMenuOpen] = useState(false)

  useEffect(() => {
    document.body.classList.add('hold-transition', 'sidebar-mini', 'layout-fixed')

    return () => {
      document.body.classList.remove('hold-transition', 'sidebar-mini', 'layout-fixed', 'sidebar-collapse', 'sidebar-open')
    }
  }, [])

  useEffect(() => {
    document.body.classList.toggle('sidebar-collapse', sidebarCollapsed)
  }, [sidebarCollapsed])

  useEffect(() => {
    document.body.classList.toggle('sidebar-open', sidebarOpen)
  }, [sidebarOpen])

  const title = page === 'profile'
    ? 'Profil Saya'
    : menuEntries.find((menu) => menu.slug === page)?.name ?? 'Dashboard'
  const selectPage = (nextPage: Page) => {
    if (nextPage !== 'profile' && !menuEntries.some((menu) => menu.slug === nextPage)) return
    setPage(nextPage)
    setSidebarOpen(false)
    setProfileMenuOpen(false)
  }
  const toggleSidebar = () => {
    if (window.matchMedia('(max-width: 991.98px)').matches) {
      setSidebarOpen((open) => !open)
      return
    }

    setSidebarCollapsed((collapsed) => !collapsed)
  }

  return (
    <div className="wrapper vms-admin-layout">
      <nav className="main-header navbar navbar-expand navbar-white navbar-light">
        <ul className="navbar-nav">
          <li className="nav-item">
            <button type="button" className="nav-link border-0 bg-transparent" onClick={toggleSidebar} aria-label="Buka atau tutup sidebar">
              <i className="fas fa-bars" />
            </button>
          </li>
          <li className="nav-item d-none d-sm-inline-block">
            <button type="button" className="nav-link border-0 bg-transparent" onClick={() => selectPage('dashboard')}>Dashboard</button>
          </li>
        </ul>

        <ul className="navbar-nav ml-auto align-items-center">
          <li className="nav-item mr-3">
            <span className={`badge ${backendReady ? 'badge-success' : 'badge-danger'} vms-health-badge`}>
              <i className={`fas ${backendReady ? 'fa-check-circle' : 'fa-times-circle'} mr-1`} />
              Server dan database
            </span>
          </li>
          <li className="nav-item dropdown">
            <button type="button" className="nav-link border-0 bg-transparent" onClick={() => setProfileMenuOpen((open) => !open)} aria-expanded={profileMenuOpen}>
              <span className="vms-avatar">{user.name.slice(0, 1).toUpperCase()}</span>
              <span className="ml-2 d-none d-md-inline">{user.name}</span>
            </button>
            {profileMenuOpen && (
              <div className="dropdown-menu dropdown-menu-lg dropdown-menu-right show vms-profile-dropdown">
                <div className="dropdown-header vms-dropdown-user">
                  <span className="vms-avatar vms-avatar-large">{user.name.slice(0, 1).toUpperCase()}</span>
                  <strong>{user.name}</strong>
                  <small>@{user.username}</small>
                </div>
                <button type="button" className="dropdown-item" onClick={() => selectPage('profile')}>
                  <i className="fas fa-user-cog mr-2 text-muted" /> Profil
                </button>
                <div className="dropdown-divider" />
                <button type="button" className="dropdown-item text-danger" onClick={onLogout}>
                  <i className="fas fa-sign-out-alt mr-2" /> Keluar
                </button>
              </div>
            )}
          </li>
        </ul>
      </nav>

      <aside className="main-sidebar sidebar-light-primary elevation-3">
        <button type="button" className="brand-link border-0 text-left" onClick={() => selectPage('dashboard')}>
          <span className="brand-image vms-brand-mark"><i className="fas fa-landmark" /></span>
          <span className="brand-text font-weight-light">VMS <strong>Admin</strong></span>
        </button>
        <div className="sidebar">
          <div className="user-panel mt-3 pb-3 mb-3 d-flex align-items-center">
            <span className="vms-avatar">{user.name.slice(0, 1).toUpperCase()}</span>
            <div className="info">
              <button type="button" className="d-block border-0 bg-transparent p-0 text-left" onClick={() => selectPage('profile')}>{user.name}</button>
              <small className="text-muted">{user.roles?.[0]?.name ?? 'Pengguna'}</small>
            </div>
          </div>
          <nav className="mt-2">
            <ul className="nav nav-pills nav-sidebar flex-column" role="menu">
              {dashboardMenu && (
                <li className="nav-item" key={dashboardMenu.id}>
                  <button type="button" className={`nav-link${page === dashboardMenu.slug ? ' active' : ''}`} aria-current={page === dashboardMenu.slug ? 'page' : undefined} onClick={() => selectPage(dashboardMenu.slug)}>
                    <i className="nav-icon fas fa-tachometer-alt" /><p>{dashboardMenu.name}</p>
                  </button>
                </li>
              )}
              {administrativeMenus.length > 0 && <li className="nav-header">MENU UTAMA</li>}
              {administrativeMenus.map((menu) => (
                <li className="nav-item" key={menu.id}>
                  <button type="button" className={`nav-link${page === menu.slug ? ' active' : ''}`} aria-current={page === menu.slug ? 'page' : undefined} onClick={() => selectPage(menu.slug)}>
                    <i className={`nav-icon fas ${menu.slug === 'users' ? 'fa-users' : 'fa-list-alt'}`} /><p>{menu.name}</p>
                  </button>
                </li>
              ))}
              {otherMenus.length > 0 && <li className="nav-header">MENU LAINNYA</li>}
              {otherMenus.map((menu) => (
                <li className="nav-item" key={menu.id}>
                  <button type="button" className={`nav-link${page === menu.slug ? ' active' : ''}`} aria-current={page === menu.slug ? 'page' : undefined} onClick={() => selectPage(menu.slug)}>
                    <i className="nav-icon fas fa-folder-open" /><p>{menu.name}</p>
                  </button>
                </li>
              ))}
            </ul>
          </nav>
        </div>
      </aside>

      <div className="content-wrapper">
        <section className="content-header">
          <div className="container-fluid d-flex align-items-center justify-content-between">
            <div>
              <h1>{title}</h1>
              <ol className="breadcrumb">
                <li className="breadcrumb-item"><button type="button" onClick={() => selectPage('dashboard')}>Beranda</button></li>
                <li className="breadcrumb-item active">{title}</li>
              </ol>
            </div>
          </div>
        </section>
        <section className="content pb-4">
          {page === 'dashboard' && <DashboardHome user={user} />}
          {page === 'users' && canAccessUsers && <UserManagement currentUser={user} />}
          {page === 'menus' && <MenuManagement
            user={user}
            onMenuChanged={async () => {
              const { data } = await api.get<DashboardUser>('/api/user')
              onUserUpdated(data)
            }}
          />}
          {page !== 'profile' && !['dashboard', 'users', 'menus'].includes(page) && menuEntries.some((menu) => menu.slug === page) && (
            <div className="container-fluid">
              <div className="card">
                <div className="card-body text-muted">Menu &quot;{title}&quot; belum memiliki konten. Tambahkan tampilan menu ini melalui kode aplikasi.</div>
              </div>
            </div>
          )}
          {page === 'profile' && (
            <ProfileSettings
              backendReady={backendReady}
              user={user}
              onAccountDeleted={onAccountDeleted}
              onUserUpdated={onUserUpdated}
              onActivationRequired={onActivationRequired}
            />
          )}
        </section>
      </div>

      <footer className="main-footer text-sm">
        <strong>Village Management System</strong>
        <span className="float-right d-none d-sm-inline">Administrasi pengguna</span>
      </footer>
    </div>
  )
}

export default AdminDashboard
