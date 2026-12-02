import { useEffect, useState, type FormEvent } from 'react'
import { api, apiError } from './lib/api'
import type { DashboardUser, MenuDefinition } from './types'

type Props = {
  user: DashboardUser
  onMenuChanged: () => Promise<void>
}

function MenuManagement({ user, onMenuChanged }: Props) {
  const isSuperAdministrator = user.roles?.some((role) => role.slug === 'super-administrator') ?? false
  const canView = isSuperAdministrator
  const canCreate = isSuperAdministrator
  const [menus, setMenus] = useState<MenuDefinition[]>([])
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [createOpen, setCreateOpen] = useState(false)
  const [editingMenu, setEditingMenu] = useState<MenuDefinition | null>(null)
  const [deletingMenu, setDeletingMenu] = useState<MenuDefinition | null>(null)
  const [deleteSaving, setDeleteSaving] = useState(false)
  const [deleteError, setDeleteError] = useState('')
  const [name, setName] = useState('')
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [refreshKey, setRefreshKey] = useState(0)
  const [updatingMenuId, setUpdatingMenuId] = useState<string | null>(null)

  useEffect(() => {
    if (!canView) return

    let active = true
    api.get<MenuDefinition[]>('/api/admin/menus')
      .then(({ data }) => {
        if (active) {
          setMenus(data)
          setError('')
        }
      })
      .catch((requestError: unknown) => {
        if (active) setError(apiError(requestError, 'Daftar menu tidak dapat dimuat.'))
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [canView, refreshKey])

  const submitMenu = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setSaving(true)
    setError('')
    setNotice('')

    try {
      const { data: savedMenu } = editingMenu
        ? await api.put<MenuDefinition>(`/api/admin/menus/${editingMenu.id}`, { name: name.trim() })
        : await api.post<MenuDefinition>('/api/admin/menus', { name: name.trim() })
      setName('')
      setCreateOpen(false)
      setEditingMenu(null)
      setNotice(`Menu "${savedMenu.name}" berhasil ${editingMenu ? 'diperbarui' : 'ditambahkan'}.`)
      if (canView) {
        setLoading(true)
        setRefreshKey((key) => key + 1)
      }

      try {
        await onMenuChanged()
      } catch {
        setError('Menu berhasil disimpan, tetapi daftar sidebar belum dapat diperbarui. Muat ulang aplikasi untuk melihatnya.')
      }
    } catch (requestError) {
      setError(apiError(requestError, 'Menu tidak dapat disimpan.'))
    } finally {
      setSaving(false)
    }
  }

  const openCreateDialog = () => {
    setEditingMenu(null)
    setName('')
    setError('')
    setCreateOpen(true)
  }

  const openEditDialog = (menu: MenuDefinition) => {
    setEditingMenu(menu)
    setName(menu.name)
    setError('')
    setCreateOpen(true)
  }

  const toggleMenuActive = async (menu: MenuDefinition) => {
    setUpdatingMenuId(menu.id)
    setError('')
    setNotice('')

    try {
      const { data: updatedMenu } = await api.put<MenuDefinition>(`/api/admin/menus/${menu.id}`, {
        is_active: !menu.is_active,
      })
      setMenus((current) => current.map((item) => item.id === updatedMenu.id ? updatedMenu : item))
      setNotice(`Menu "${updatedMenu.name}" berhasil ${updatedMenu.is_active ? 'diaktifkan' : 'dinonaktifkan'}.`)
      await onMenuChanged()
    } catch (requestError: unknown) {
      setError(apiError(requestError, 'Status menu tidak dapat diperbarui.'))
    } finally {
      setUpdatingMenuId(null)
    }
  }

  const confirmDeleteMenu = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (!deletingMenu) return

    setDeleteSaving(true)
    setDeleteError('')
    try {
      await api.delete(`/api/admin/menus/${deletingMenu.id}`)
      setMenus((current) => current.filter((menu) => menu.id !== deletingMenu.id))
      setNotice(`Menu "${deletingMenu.name}" berhasil dihapus.`)
      setDeletingMenu(null)
    } catch (requestError: unknown) {
      setDeleteError(apiError(requestError, 'Menu tidak dapat dihapus.'))
      return
    } finally {
      setDeleteSaving(false)
    }

    try {
      await onMenuChanged()
    } catch {
      setError('Menu berhasil dihapus, tetapi daftar sidebar belum dapat diperbarui. Muat ulang aplikasi untuk melihat perubahan.')
    }
  }

  return (
    <div className="container-fluid">
      {notice && <div className="alert alert-success">{notice}</div>}
      {error && <div className="alert alert-danger">{error}</div>}

      <div className="card">
        <div className="card-header d-flex flex-wrap align-items-center">
          <div>
            <h3 className="card-title">Daftar menu sidebar</h3>
            {canView && <div className="text-muted text-sm mt-1">{menus.length} menu</div>}
          </div>
          {canCreate && (
            <button type="button" className="btn btn-primary btn-sm ml-auto" onClick={openCreateDialog}>
              <i className="fas fa-plus mr-1" /> Tambah menu
            </button>
          )}
        </div>
        {canView
          ? <div className="card-body p-0">
              <div className="table-responsive">
                <table className="table table-hover mb-0">
                  <thead>
                    <tr><th>Nama menu</th><th>Jenis</th><th>Status</th><th>Akses</th><th>Slug</th><th>Aksi</th></tr>
                  </thead>
                  <tbody>
                    {loading && <tr><td colSpan={6} className="text-center text-muted py-4">Memuat daftar menu…</td></tr>}
                    {!loading && menus.length === 0 && <tr><td colSpan={6} className="text-center text-muted py-4">Belum ada menu.</td></tr>}
                    {!loading && menus.map((menu) => (
                      <tr key={menu.id}>
                        <td><strong>{menu.name}</strong></td>
                        <td><span className={`badge ${menu.is_system ? 'badge-secondary' : 'badge-info'}`}>{menu.is_system ? 'Statis' : 'Dinamis'}</span></td>
                        <td><span className={`badge ${menu.is_active ? 'badge-success' : 'badge-secondary'}`}>{menu.is_active ? 'Aktif' : 'Nonaktif'}</span></td>
                        <td>
                          {menu.is_system
                            ? <span className="text-muted">Sistem</span>
                            : <span className={`badge ${menu.has_non_super_admin_assignments ? 'badge-warning' : 'badge-light'}`}>
                                {menu.has_non_super_admin_assignments ? 'Sudah diberikan' : 'Kosong'}
                              </span>}
                        </td>
                        <td><code>{menu.slug}</code></td>
                        <td>
                          {menu.is_system
                            ? <span className="text-muted">Menu sistem</span>
                            : <div className="d-flex flex-wrap" style={{ gap: '0.4rem' }}>
                                <button type="button" className="btn btn-sm btn-outline-primary" disabled={updatingMenuId !== null || saving} onClick={() => openEditDialog(menu)}>
                                  <i className="fas fa-edit mr-1" /> Edit
                                </button>
                                <button type="button" className={`btn btn-sm ${menu.is_active ? 'btn-outline-secondary' : 'btn-outline-success'}`} disabled={updatingMenuId !== null || saving} onClick={() => void toggleMenuActive(menu)}>
                                  {updatingMenuId === menu.id ? 'Menyimpan…' : menu.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                </button>
                                <button
                                  type="button"
                                  className="btn btn-sm btn-outline-danger"
                                  disabled={menu.has_non_super_admin_assignments || updatingMenuId !== null || saving}
                                  title={menu.has_non_super_admin_assignments ? 'Izin menu telah diberikan ke pengguna atau role lain.' : 'Hapus menu kosong'}
                                  onClick={() => { setDeleteError(''); setDeletingMenu(menu) }}
                                >
                                  <i className="fas fa-trash-alt mr-1" /> Hapus
                                </button>
                              </div>}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <div className="p-3 text-muted text-sm">Menu dinamis baru membuka halaman kosong sampai kontennya dibuat di kode.</div>
            </div>
          : <div className="card-body text-muted">Anda dapat menambahkan menu, tetapi tidak memiliki izin melihat daftar menu.</div>}
      </div>

      {createOpen && (
        <div className="vms-modal-backdrop">
          <div className="modal show d-block" role="dialog" aria-modal="true" aria-labelledby="create-menu-title">
            <div className="modal-dialog">
              <form className="modal-content" onSubmit={submitMenu}>
                <div className="modal-header">
                  <h5 id="create-menu-title" className="modal-title">{editingMenu ? 'Edit menu sidebar' : 'Tambah menu sidebar'}</h5>
                  <button type="button" className="close" onClick={() => { setCreateOpen(false); setEditingMenu(null) }} aria-label="Tutup">×</button>
                </div>
                <div className="modal-body">
                  {error && <div className="alert alert-danger">{error}</div>}
                  <div className="form-group mb-0">
                    <label htmlFor="new-menu-name">Nama menu</label>
                    <input id="new-menu-name" className="form-control" required maxLength={100} autoFocus value={name} onChange={(event) => setName(event.target.value)} />
                    <small className="form-text text-muted">
                      {editingMenu
                        ? 'Slug dan nama permission menu akan diperbarui mengikuti nama baru. Isi halaman tetap perlu dibuat melalui kode.'
                        : 'Permission Lihat, Buat, Edit, dan Hapus dibuat otomatis. Isi halaman menu dapat ditambahkan kemudian melalui kode.'}
                    </small>
                  </div>
                </div>
                <div className="modal-footer">
                  <button type="button" className="btn btn-default" onClick={() => { setCreateOpen(false); setEditingMenu(null) }} disabled={saving}>Batal</button>
                  <button type="submit" className="btn btn-primary" disabled={saving || !name.trim()}>
                    {saving ? 'Menyimpan…' : editingMenu ? 'Simpan perubahan' : 'Simpan menu'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      )}

      {deletingMenu && (
        <div className="vms-modal-backdrop">
          <div className="modal show d-block" role="dialog" aria-modal="true" aria-labelledby="delete-menu-title">
            <div className="modal-dialog">
              <form className="modal-content" onSubmit={confirmDeleteMenu}>
                <div className="modal-header">
                  <h5 id="delete-menu-title" className="modal-title">Konfirmasi hapus menu</h5>
                  <button type="button" className="close" onClick={() => setDeletingMenu(null)} aria-label="Tutup" disabled={deleteSaving}>×</button>
                </div>
                <div className="modal-body">
                  {deleteError && <div className="alert alert-danger">{deleteError}</div>}
                  <p>Hapus menu <strong>{deletingMenu.name}</strong>?</p>
                  <div className="alert alert-warning mb-0">
                    Menu dan permission terkait akan dihapus. Menu hanya dapat dihapus jika izinnya belum diberikan kepada pengguna atau role selain Super Administrator.
                  </div>
                </div>
                <div className="modal-footer">
                  <button type="button" className="btn btn-default" onClick={() => setDeletingMenu(null)} disabled={deleteSaving}>Batal</button>
                  <button type="submit" className="btn btn-danger" disabled={deleteSaving}>
                    {deleteSaving ? 'Menghapus…' : 'Ya, hapus menu'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      )}
    </div>
  )
}

export default MenuManagement
