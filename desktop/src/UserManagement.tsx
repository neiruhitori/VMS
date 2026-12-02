import { useEffect, useRef, useState, type FormEvent } from 'react'
import { api, apiError } from './lib/api'
import type { DashboardUser, ManagedUser, MenuDefinition, UserPermission, UserRole } from './types'

type Props = {
  currentUser: DashboardUser
}

type UserDraft = {
  name: string
  username: string
  email: string
  password: string
  password_confirmation: string
  role_ids: string[]
  permission_ids: string[]
  is_active: boolean
}

type DataTablesResponse<T> = {
  draw: number
  data: T[]
  recordsTotal: number
  recordsFiltered: number
}

const pageSize = 15
const blankDraft: UserDraft = {
  name: '',
  username: '',
  email: '',
  password: '',
  password_confirmation: '',
  role_ids: [],
  permission_ids: [],
  is_active: true,
}

function UserManagement({ currentUser }: Props) {
  const [users, setUsers] = useState<ManagedUser[]>([])
  const [roles, setRoles] = useState<UserRole[]>([])
  const [menus, setMenus] = useState<MenuDefinition[]>([])
  const [draft, setDraft] = useState<UserDraft | null>(null)
  const [editingUserId, setEditingUserId] = useState<string | null>(null)
  const [deletingUser, setDeletingUser] = useState<ManagedUser | null>(null)
  const [deletePassword, setDeletePassword] = useState('')
  const [recipientId, setRecipientId] = useState('')
  const [recipients, setRecipients] = useState<Array<Pick<ManagedUser, 'id' | 'name' | 'username'>>>([])
  const [recipientsLoading, setRecipientsLoading] = useState(false)
  const [deleteError, setDeleteError] = useState('')
  const [search, setSearch] = useState('')
  const [appliedSearch, setAppliedSearch] = useState('')
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [total, setTotal] = useState(0)
  const [refreshKey, setRefreshKey] = useState(0)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [deleting, setDeleting] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [rolesError, setRolesError] = useState('')
  const [menusError, setMenusError] = useState('')
  const [sort, setSort] = useState({ column: 0, direction: 'asc' as 'asc' | 'desc' })
  const draw = useRef(0)
  const isSuperAdministrator = currentUser.roles?.some((role) => role.slug === 'super-administrator') ?? false
  const hasPermission = (slug: string) => isSuperAdministrator || (currentUser.permissions?.includes(slug) ?? false)
  const canViewUsers = hasPermission('users.view')
  const canCreateUsers = hasPermission('users.create')
  const canEditUsers = hasPermission('users.edit')
  const canDeleteUsers = hasPermission('users.delete')
  const canLoadUsers = canViewUsers || canEditUsers || canDeleteUsers
  const canShowActions = canEditUsers || canDeleteUsers
  const assignableMenus = menus.filter((menu) => !menu.is_system)
  const availablePermissions = assignableMenus.flatMap((menu) => menu.permissions.filter((permission) => !permission.slug.endsWith('.manage')))

  useEffect(() => {
    if (!canLoadUsers) {
      return
    }

    let active = true
    const columns = [
      { data: 'name', name: 'name', searchable: true, orderable: true },
      { data: 'email', name: 'email', searchable: true, orderable: true },
      { data: 'roles', name: 'roles.name', searchable: false, orderable: false },
      { data: 'is_active', name: 'is_active', searchable: false, orderable: true },
    ]
    api.get<DataTablesResponse<ManagedUser>>('/api/admin/users', {
      params: {
        draw: ++draw.current,
        start: (page - 1) * pageSize,
        length: pageSize,
        search: { value: appliedSearch, regex: false },
        columns,
        order: [{ column: sort.column, dir: sort.direction }],
      },
    })
      .then(({ data }) => {
        if (!active) return
        setError('')
        setUsers(data.data)
        setLastPage(Math.max(1, Math.ceil(data.recordsFiltered / pageSize)))
        setTotal(data.recordsFiltered)
      })
      .catch((requestError: unknown) => {
        if (active) setError(apiError(requestError, 'Daftar pengguna tidak dapat dimuat.'))
      })
      .finally(() => {
        if (active) setLoading(false)
      })

    return () => {
      active = false
    }
  }, [appliedSearch, canLoadUsers, page, refreshKey, sort])

  useEffect(() => {
    if (!isSuperAdministrator) return

    let active = true
    api.get<{ data: UserRole[] }>('/api/admin/roles', { params: { per_page: 100 } })
      .then(({ data }) => {
        if (active) setRoles(data.data)
      })
      .catch((requestError: unknown) => {
        if (active) setRolesError(apiError(requestError, 'Daftar jabatan tidak dapat dimuat.'))
      })

    return () => {
      active = false
    }
  }, [isSuperAdministrator])

  useEffect(() => {
    if (!isSuperAdministrator) return

    let active = true
    api.get<MenuDefinition[]>('/api/admin/menus')
      .then(({ data }) => {
        if (active) setMenus(data)
      })
      .catch((requestError: unknown) => {
        if (active) setMenusError(apiError(requestError, 'Daftar menu tidak dapat dimuat.'))
      })

    return () => {
      active = false
    }
  }, [isSuperAdministrator])

  const startCreate = () => {
    if (!canCreateUsers) return
    setEditingUserId(null)
    setDraft({ ...blankDraft })
    setError('')
    setNotice('')
  }

  const startEdit = (user: ManagedUser) => {
    if (!canEditUsers) return
    setEditingUserId(user.id)
    setDraft({
      ...blankDraft,
      name: user.name,
      username: user.username,
      email: user.email,
      role_ids: user.roles?.map((role) => role.id) ?? [],
      permission_ids: user.direct_permissions?.map((permission) => permission.id) ?? [],
      is_active: user.is_active,
    })
    setError('')
    setNotice('')
  }

  const closeEditor = () => {
    setDraft(null)
    setEditingUserId(null)
  }

  const toggleRole = (roleId: string) => {
    const role = roles.find((item) => item.id === roleId)
    setDraft((current) => {
      if (!current) return current
      const selected = current.role_ids.includes(roleId)
      return {
        ...current,
        role_ids: selected
          ? current.role_ids.filter((id) => id !== roleId)
          : [...current.role_ids, roleId],
        permission_ids: role?.slug === 'super-administrator' ? [] : current.permission_ids,
      }
    })
  }

  const togglePermission = (permissionId: string) => {
    const permission = availablePermissions.find((item) => item.id === permissionId)
    if (!permission) return

    setDraft((current) => {
      if (!current) return current
      const selected = current.permission_ids.includes(permissionId)
      let nextIds = selected
        ? current.permission_ids.filter((id) => id !== permissionId)
        : [...current.permission_ids, permissionId]

      if (permission.slug.endsWith('.manage')) {
        const viewPermission = availablePermissions.find((item) => item.slug === `${permission.module}.view`)
        if (viewPermission && !selected && !nextIds.includes(viewPermission.id)) {
          nextIds = [...nextIds, viewPermission.id]
        }
      } else if (permission.slug.endsWith('.view') && selected) {
        const managePermission = availablePermissions.find((item) => item.slug === `${permission.module}.manage`)
        if (managePermission) nextIds = nextIds.filter((id) => id !== managePermission.id)
      }

      return { ...current, permission_ids: nextIds }
    })
  }

  const openDelete = (user: ManagedUser) => {
    const needsTransfer = user.roles?.some((role) => role.slug === 'super-administrator') ?? false
    setDeletingUser(user)
    setDeletePassword('')
    setRecipientId('')
    setDeleteError('')
    setRecipients([])
    setRecipientsLoading(needsTransfer)
  }

  useEffect(() => {
    if (!deletingUser || !deletingUser.roles?.some((role) => role.slug === 'super-administrator')) return

    let active = true
    api.get<Array<Pick<ManagedUser, 'id' | 'name' | 'username'>>>('/api/admin/users/transfer-candidates')
      .then(({ data }) => {
        if (!active) return
        const eligible = data.filter((candidate) => candidate.id !== deletingUser.id)
        setRecipients(eligible)
        setRecipientId(eligible[0]?.id ?? '')
      })
      .catch((requestError: unknown) => {
        if (active) setDeleteError(apiError(requestError, 'Daftar calon penerima role tidak dapat dimuat.'))
      })
      .finally(() => {
        if (active) setRecipientsLoading(false)
      })

    return () => {
      active = false
    }
  }, [deletingUser])

  const submitUser = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (!draft) return

    setSaving(true)
    setError('')
    setNotice('')
    const payload: Record<string, unknown> = {
      name: draft.name,
      username: draft.username,
      email: draft.email,
    }
    if (isSuperAdministrator) payload.role_ids = draft.role_ids
    if (isSuperAdministrator) {
      payload.permission_ids = draft.permission_ids.filter((id) => availablePermissions.some((permission) => permission.id === id))
    }
    if (draft.password) {
      payload.password = draft.password
      payload.password_confirmation = draft.password_confirmation
    }
    if (editingUserId) payload.is_active = draft.is_active

    try {
      if (editingUserId) {
        await api.put(`/api/admin/users/${editingUserId}`, payload)
        setNotice('Data pengguna berhasil diperbarui.')
      } else {
        if (!draft.password) {
          setError('Password wajib diisi untuk akun baru.')
          setSaving(false)
          return
        }
        await api.post('/api/admin/users', payload)
        setNotice('Akun berhasil dibuat. Email aktivasi telah dikirim kepada pengguna.')
      }
      closeEditor()
      setPage(1)
      setRefreshKey((key) => key + 1)
    } catch (requestError) {
      setError(apiError(requestError, 'Perubahan pengguna tidak dapat disimpan.'))
    } finally {
      setSaving(false)
    }
  }

  const searchUsers = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    const nextSearch = search.trim()
    if (nextSearch === appliedSearch && page === 1) return
    setLoading(true)
    setPage(1)
    setAppliedSearch(nextSearch)
  }

  const sortBy = (column: number) => {
    setLoading(true)
    setPage(1)
    setSort((current) => ({
      column,
      direction: current.column === column && current.direction === 'asc' ? 'desc' : 'asc',
    }))
  }

  const deleteUser = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (!deletingUser) return

    setDeleting(true)
    setDeleteError('')
    const data: { password: string; transfer_to_user_id?: string } = { password: deletePassword }
    if (deletingUser.roles?.some((role) => role.slug === 'super-administrator')) {
      data.transfer_to_user_id = recipientId
    }

    try {
      await api.delete(`/api/admin/users/${deletingUser.id}`, { data })
      setNotice(`Akun ${deletingUser.username} berhasil dihapus.`)
      setDeletingUser(null)
      setLoading(true)
      setRefreshKey((key) => key + 1)
    } catch (requestError) {
      setDeleteError(apiError(requestError, 'Akun pengguna tidak dapat dihapus.'))
    } finally {
      setDeleting(false)
    }
  }

  const permissionLabels: Record<string, string> = {
    view: 'Lihat',
    create: 'Buat',
    edit: 'Edit',
    delete: 'Hapus',
  }
  const permissionLabel = (permission: UserPermission) => permissionLabels[permission.slug.split('.').pop() ?? ''] ?? permission.name
  const selectedSuperAdministratorRole = draft?.role_ids.some((roleId) => roles.some((role) => role.id === roleId && role.slug === 'super-administrator')) ?? false

  return (
    <div className="container-fluid">
      {notice && <div className="alert alert-success alert-dismissible">{notice}<button type="button" className="close" onClick={() => setNotice('')} aria-label="Tutup">×</button></div>}
      {error && <div className="alert alert-danger">{error}</div>}

      <div className="card">
        <div className="card-header d-flex flex-wrap align-items-center justify-content-between">
          <div>
            <h3 className="card-title">Daftar pengguna</h3>
            <div className="text-muted text-sm mt-1">{total} akun terdaftar</div>
          </div>
          <div className="vms-user-toolbar d-flex align-items-center justify-content-end mt-2 mt-md-0">
            {canLoadUsers && <form className="input-group input-group-sm mr-2 vms-user-search-form" onSubmit={searchUsers}>
              <input className="form-control" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Cari nama, username, email" aria-label="Cari pengguna" />
              <div className="input-group-append">
                <button className="btn btn-default" type="submit" aria-label="Cari"><i className="fas fa-search" /></button>
              </div>
            </form>}
            {canCreateUsers && <button type="button" className="btn btn-primary btn-sm" onClick={startCreate}><i className="fas fa-user-plus mr-1" /> Tambah user</button>}
          </div>
        </div>
        {canLoadUsers ? <div className="card-body p-0">
          <div className="table-responsive">
            <table className="table table-hover mb-0">
              <thead>
                <tr>
                  <th aria-sort={sort.column === 0 ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>
                    <button type="button" className="vms-table-sort" onClick={() => sortBy(0)}>Nama {sort.column === 0 && <i className={`fas fa-sort-${sort.direction === 'asc' ? 'up' : 'down'} ml-1`} />}</button>
                  </th>
                  <th aria-sort={sort.column === 1 ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>
                    <button type="button" className="vms-table-sort" onClick={() => sortBy(1)}>Email {sort.column === 1 && <i className={`fas fa-sort-${sort.direction === 'asc' ? 'up' : 'down'} ml-1`} />}</button>
                  </th>
                  <th>Jabatan</th>
                  <th aria-sort={sort.column === 3 ? (sort.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>
                    <button type="button" className="vms-table-sort" onClick={() => sortBy(3)}>Status akun {sort.column === 3 && <i className={`fas fa-sort-${sort.direction === 'asc' ? 'up' : 'down'} ml-1`} />}</button>
                  </th>
                  {canShowActions && <th className="text-right">Aksi</th>}
                </tr>
              </thead>
              <tbody>
                {loading && <tr><td colSpan={canShowActions ? 5 : 4} className="text-center text-muted py-4">Memuat daftar pengguna…</td></tr>}
                {!loading && users.length === 0 && <tr><td colSpan={canShowActions ? 5 : 4} className="text-center text-muted py-4">Tidak ada pengguna yang cocok.</td></tr>}
                {!loading && users.map((user) => (
                  <tr key={user.id}>
                    <td>
                      <strong>{user.name}</strong>
                      <div className="text-muted text-sm">@{user.username}</div>
                    </td>
                    <td>{user.email}</td>
                    <td>{user.roles?.map((role) => role.name).join(', ') || '—'}</td>
                    <td>
                      {user.is_active
                        ? <span className="badge badge-success">Aktif</span>
                        : user.email_verified_at
                          ? <span className="badge badge-secondary">Nonaktif</span>
                          : <span className="badge badge-warning">Menunggu aktivasi</span>}
                    </td>
                    {canShowActions && (
                      <td className="text-right">
                        {canEditUsers && <button type="button" className="btn btn-outline-primary btn-xs mr-1" onClick={() => startEdit(user)}><i className="fas fa-pen mr-1" /> Ubah</button>}
                        {canDeleteUsers && user.id !== currentUser.id && (
                          <button type="button" className="btn btn-outline-danger btn-xs" onClick={() => openDelete(user)} aria-label={`Hapus ${user.name}`}><i className="fas fa-trash" /></button>
                        )}
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div> : <div className="card-body text-muted">Anda memiliki izin untuk membuat akun, tetapi tidak memiliki izin melihat daftar pengguna.</div>}
        {canLoadUsers && <div className="card-footer clearfix">
          <span className="text-sm text-muted">Halaman {page} dari {lastPage}</span>
          <ul className="pagination pagination-sm m-0 float-right">
            <li className={`page-item${page <= 1 ? ' disabled' : ''}`}>
              <button type="button" className="page-link" disabled={page <= 1} onClick={() => { setLoading(true); setPage((current) => current - 1) }}>Sebelumnya</button>
            </li>
            <li className={`page-item${page >= lastPage ? ' disabled' : ''}`}>
              <button type="button" className="page-link" disabled={page >= lastPage} onClick={() => { setLoading(true); setPage((current) => current + 1) }}>Berikutnya</button>
            </li>
          </ul>
        </div>}
      </div>

      {draft && (
        <div className="vms-modal-backdrop">
          <div className="modal show d-block" role="dialog" aria-modal="true" aria-labelledby="user-editor-title">
            <div className="modal-dialog modal-lg">
              <form className="modal-content" onSubmit={submitUser}>
                <div className="modal-header">
                  <h5 id="user-editor-title" className="modal-title">{editingUserId ? 'Ubah data pengguna' : 'Tambah pengguna baru'}</h5>
                  <button type="button" className="close" onClick={closeEditor} aria-label="Tutup">×</button>
                </div>
                <div className="modal-body">
                  {error && <div className="alert alert-danger">{error}</div>}
                  <div className="row">
                    <div className="col-md-6 form-group">
                      <label htmlFor="managed-name">Nama lengkap</label>
                      <input id="managed-name" className="form-control" required maxLength={255} value={draft.name} onChange={(event) => setDraft({ ...draft, name: event.target.value })} />
                    </div>
                    <div className="col-md-6 form-group">
                      <label htmlFor="managed-username">Username</label>
                      <input id="managed-username" className="form-control" required maxLength={100} value={draft.username} onChange={(event) => setDraft({ ...draft, username: event.target.value })} />
                    </div>
                    <div className="col-md-6 form-group">
                      <label htmlFor="managed-email">Email</label>
                      <input id="managed-email" type="email" className="form-control" required value={draft.email} onChange={(event) => setDraft({ ...draft, email: event.target.value })} />
                    </div>
                    <div className="col-md-6 form-group">
                      <label htmlFor="managed-password">{editingUserId ? 'Password baru (opsional)' : 'Password'}</label>
                      <input id="managed-password" type="password" autoComplete="new-password" className="form-control" minLength={8} required={!editingUserId} value={draft.password} onChange={(event) => setDraft({ ...draft, password: event.target.value })} />
                    </div>
                    {draft.password && (
                      <div className="col-md-6 form-group">
                        <label htmlFor="managed-password-confirmation">Konfirmasi password</label>
                        <input id="managed-password-confirmation" type="password" autoComplete="new-password" className="form-control" required value={draft.password_confirmation} onChange={(event) => setDraft({ ...draft, password_confirmation: event.target.value })} />
                      </div>
                    )}
                  </div>
                  {isSuperAdministrator && (
                    <div className="form-group">
                      <label className="d-block">Jabatan</label>
                      {rolesError && <p className="text-danger text-sm">{rolesError}</p>}
                      <div className="vms-role-options">
                        {roles.map((role) => (
                          <label className="vms-role-option" key={role.id}>
                            <input type="checkbox" checked={draft.role_ids.includes(role.id)} onChange={() => toggleRole(role.id)} />
                            <span>{role.name}</span>
                          </label>
                        ))}
                      </div>
                    </div>
                  )}
                  {isSuperAdministrator && (
                    <div className="form-group">
                      {selectedSuperAdministratorRole
                        ? <p className="form-text text-success mb-0">Jabatan Super Administrator otomatis memiliki akses penuh ke seluruh menu dan permission.</p>
                        : <>
                            <label className="d-block">Akses menu dan permission</label>
                            <small className="form-text text-muted mt-0 mb-2">Menu dan aksi ditampilkan dari katalog menu. Permission dari jabatan yang dipilih juga tetap berlaku.</small>
                            {menusError && <p className="text-danger text-sm">{menusError}</p>}
                            <div className="vms-menu-access-list">
                              {assignableMenus.map((menu) => (
                                <div className="vms-menu-access-row" key={menu.id}>
                                  <strong className={`vms-menu-access-name${menu.is_active ? '' : ' text-muted'}`}>
                                    {menu.name}{!menu.is_active && <small className="d-block">Menu nonaktif</small>}
                                  </strong>
                                  <div className="vms-menu-access-actions">
                                    {menu.permissions.filter((permission) => !permission.slug.endsWith('.manage')).map((permission) => (
                                      <label className="vms-role-option" key={permission.id}>
                                        <input type="checkbox" checked={draft.permission_ids.includes(permission.id)} onChange={() => togglePermission(permission.id)} />
                                        <span>{permissionLabel(permission)}</span>
                                      </label>
                                    ))}
                                  </div>
                                </div>
                              ))}
                              {assignableMenus.length === 0 && !menusError && <p className="text-muted mb-0">Belum ada menu dinamis yang dapat diatur.</p>}
                            </div>
                          </>}
                    </div>
                  )}
                  {editingUserId && (
                    <div className="form-group mb-0">
                      <div className="custom-control custom-switch">
                        <input id="managed-active" type="checkbox" className="custom-control-input" checked={draft.is_active} onChange={(event) => setDraft({ ...draft, is_active: event.target.checked })} />
                        <label className="custom-control-label" htmlFor="managed-active">Akun aktif</label>
                      </div>
                      <small className="form-text text-muted">Jika alamat email diubah, pengguna harus mengaktifkan email baru sebelum login.</small>
                    </div>
                  )}
                </div>
                <div className="modal-footer">
                  <button type="button" className="btn btn-default" onClick={closeEditor} disabled={saving}>Batal</button>
                  <button type="submit" className="btn btn-primary" disabled={saving}>
                    {saving ? 'Menyimpan…' : editingUserId ? 'Simpan perubahan' : 'Buat akun'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      )}

      {deletingUser && (
        <div className="vms-modal-backdrop">
          <div className="modal show d-block" role="dialog" aria-modal="true" aria-labelledby="delete-user-title">
            <div className="modal-dialog">
              <form className="modal-content" onSubmit={deleteUser}>
                <div className="modal-header">
                  <h5 id="delete-user-title" className="modal-title">Hapus pengguna</h5>
                  <button type="button" className="close" onClick={() => setDeletingUser(null)} aria-label="Tutup">×</button>
                </div>
                <div className="modal-body">
                  {deleteError && <div className="alert alert-danger">{deleteError}</div>}
                  <p>Hapus akun <strong>{deletingUser.name}</strong> (@{deletingUser.username})?</p>
                  {deletingUser.roles?.some((role) => role.slug === 'super-administrator') && (
                    <div className="form-group">
                      <label htmlFor="delete-role-recipient">Pindahkan role Super Administrator kepada</label>
                      <select id="delete-role-recipient" className="form-control" required value={recipientId} disabled={recipientsLoading || recipients.length === 0} onChange={(event) => setRecipientId(event.target.value)}>
                        <option value="">{recipientsLoading ? 'Memuat pengguna…' : 'Pilih pengguna penerima'}</option>
                        {recipients.map((recipient) => (
                          <option value={recipient.id} key={recipient.id}>{recipient.name} (@{recipient.username})</option>
                        ))}
                      </select>
                      <small className="form-text text-muted">Penerima harus aktif dan sudah memverifikasi email.</small>
                    </div>
                  )}
                  <div className="form-group mb-0">
                    <label htmlFor="confirm-admin-password">Password Anda</label>
                    <input id="confirm-admin-password" type="password" autoComplete="current-password" className="form-control" required value={deletePassword} onChange={(event) => setDeletePassword(event.target.value)} />
                  </div>
                </div>
                <div className="modal-footer">
                  <button type="button" className="btn btn-default" onClick={() => setDeletingUser(null)} disabled={deleting}>Batal</button>
                  <button type="submit" className="btn btn-danger" disabled={deleting || recipientsLoading || (Boolean(deletingUser.roles?.some((role) => role.slug === 'super-administrator')) && !recipientId)}>
                    {deleting ? 'Menghapus…' : 'Konfirmasi hapus'}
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

export default UserManagement
