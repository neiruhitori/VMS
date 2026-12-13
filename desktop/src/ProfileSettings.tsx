import { useEffect, useState, type FormEvent } from 'react'
import { api, apiError } from './lib/api'
import type { DashboardUser, ManagedUser } from './types'

type Props = {
  backendReady: boolean
  user: DashboardUser
  onAccountDeleted: () => void
  onUserUpdated: (user: DashboardUser) => void
  onActivationRequired: (email: string, resendAfter: number, message: string, userId: string, statusToken: string) => Promise<void>
}

type TransferCandidate = Pick<ManagedUser, 'id' | 'name' | 'username'>
type ProfileUpdateResponse = { user: DashboardUser }

function ProfileSettings({ backendReady, user, onAccountDeleted, onUserUpdated, onActivationRequired }: Props) {
  const [name, setName] = useState(user.name)
  const [email, setEmail] = useState(user.email)
  const [profileSaving, setProfileSaving] = useState(false)
  const [profileMessage, setProfileMessage] = useState('')
  const [profileError, setProfileError] = useState('')
  const [currentPassword, setCurrentPassword] = useState('')
  const [newPassword, setNewPassword] = useState('')
  const [passwordConfirmation, setPasswordConfirmation] = useState('')
  const [passwordSaving, setPasswordSaving] = useState(false)
  const [passwordMessage, setPasswordMessage] = useState('')
  const [passwordError, setPasswordError] = useState('')
  const [deleteOpen, setDeleteOpen] = useState(false)
  const [deletePassword, setDeletePassword] = useState('')
  const [recipientId, setRecipientId] = useState('')
  const [recipients, setRecipients] = useState<TransferCandidate[]>([])
  const [recipientsLoading, setRecipientsLoading] = useState(false)
  const [deleteSaving, setDeleteSaving] = useState(false)
  const [deleteError, setDeleteError] = useState('')
  const isSuperAdministrator = user.roles?.some((role) => role.slug === 'super-administrator') ?? false

  useEffect(() => {
    if (!deleteOpen || !isSuperAdministrator) return

    let active = true
    api.get<TransferCandidate[]>('/api/admin/users/transfer-candidates')
      .then(({ data }) => {
        if (!active) return
        const eligible = data.filter((candidate) => candidate.id !== user.id)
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
  }, [deleteOpen, isSuperAdministrator, user.id])

  const updateProfile = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setProfileSaving(true)
    setProfileError('')
    setProfileMessage('')

    try {
      const response = await api.put<ProfileUpdateResponse | {
        status: string
        email: string
        user_id: string
        activation_status_token: string
        resend_after: number
        message: string
      }>('/api/profile', { name, email })

      if (response.status === 202 && 'status' in response.data) {
        await onActivationRequired(
          response.data.email,
          response.data.resend_after,
          response.data.message,
          response.data.user_id,
          response.data.activation_status_token,
        )
        return
      }

      const updatedUser = (response.data as ProfileUpdateResponse).user
      onUserUpdated({
        ...updatedUser,
        permissions: user.permissions,
        menus: user.menus,
      })
      setName(updatedUser.name)
      setEmail(updatedUser.email)
      setProfileMessage('Informasi profil berhasil diperbarui.')
    } catch (requestError) {
      setProfileError(apiError(requestError, 'Profil tidak dapat diperbarui.'))
    } finally {
      setProfileSaving(false)
    }
  }

  const updatePassword = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setPasswordSaving(true)
    setPasswordError('')
    setPasswordMessage('')

    try {
      const { data } = await api.put<{ message: string }>('/api/profile/password', {
        current_password: currentPassword,
        password: newPassword,
        password_confirmation: passwordConfirmation,
      })
      setCurrentPassword('')
      setNewPassword('')
      setPasswordConfirmation('')
      setPasswordMessage(data.message)
    } catch (requestError) {
      setPasswordError(apiError(requestError, 'Password tidak dapat diperbarui.'))
    } finally {
      setPasswordSaving(false)
    }
  }

  const deleteAccount = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setDeleteSaving(true)
    setDeleteError('')
    const data: { password: string; transfer_to_user_id?: string } = { password: deletePassword }
    if (isSuperAdministrator) data.transfer_to_user_id = recipientId

    try {
      await api.delete('/api/profile', { data })
      onAccountDeleted()
    } catch (requestError) {
      setDeleteError(apiError(requestError, 'Akun tidak dapat dihapus.'))
    } finally {
      setDeleteSaving(false)
    }
  }

  const openDeleteDialog = () => {
    setDeleteError('')
    setRecipientsLoading(isSuperAdministrator)
    setDeleteOpen(true)
  }

  return (
    <div className="container-fluid">
      <div className="row">
        <div className="col-lg-7">
          <div className="card card-primary card-outline">
            <div className="card-header">
              <h3 className="card-title"><i className="fas fa-user-edit mr-2 text-primary" />Informasi profil</h3>
            </div>
            <form onSubmit={updateProfile}>
              <div className="card-body">
                {profileMessage && <div className="alert alert-success">{profileMessage}</div>}
                {profileError && <div className="alert alert-danger">{profileError}</div>}
                <div className="form-group">
                  <label htmlFor="profile-name">Nama</label>
                  <input id="profile-name" className="form-control" autoComplete="name" required maxLength={255} disabled={!backendReady || profileSaving} value={name} onChange={(event) => setName(event.target.value)} />
                </div>
                <div className="form-group mb-0">
                  <label htmlFor="profile-email">Email</label>
                  <input id="profile-email" type="email" className="form-control" autoComplete="email" required disabled={!backendReady || profileSaving} value={email} onChange={(event) => setEmail(event.target.value)} />
                  <small className="form-text text-muted">Mengubah email akan mengirim tautan aktivasi ke alamat baru dan mengeluarkan Anda dari aplikasi.</small>
                </div>
              </div>
              <div className="card-footer">
                <button type="submit" className="btn btn-primary" disabled={!backendReady || profileSaving}>
                  {profileSaving ? 'Menyimpan…' : 'Simpan profil'}
                </button>
              </div>
            </form>
          </div>

          <div className="card">
            <div className="card-header">
              <h3 className="card-title"><i className="fas fa-lock mr-2 text-primary" />Ubah password</h3>
            </div>
            <form onSubmit={updatePassword}>
              <div className="card-body">
                {passwordMessage && <div className="alert alert-success">{passwordMessage}</div>}
                {passwordError && <div className="alert alert-danger">{passwordError}</div>}
                <div className="form-group">
                  <label htmlFor="current-password">Password saat ini</label>
                  <input id="current-password" type="password" autoComplete="current-password" className="form-control" required disabled={!backendReady || passwordSaving} value={currentPassword} onChange={(event) => setCurrentPassword(event.target.value)} />
                </div>
                <div className="form-group">
                  <label htmlFor="new-password-profile">Password baru</label>
                  <input id="new-password-profile" type="password" autoComplete="new-password" minLength={8} className="form-control" required disabled={!backendReady || passwordSaving} value={newPassword} onChange={(event) => setNewPassword(event.target.value)} />
                </div>
                <div className="form-group mb-0">
                  <label htmlFor="confirm-new-password-profile">Konfirmasi password baru</label>
                  <input id="confirm-new-password-profile" type="password" autoComplete="new-password" minLength={8} className="form-control" required disabled={!backendReady || passwordSaving} value={passwordConfirmation} onChange={(event) => setPasswordConfirmation(event.target.value)} />
                </div>
              </div>
              <div className="card-footer">
                <button type="submit" className="btn btn-primary" disabled={!backendReady || passwordSaving}>
                  {passwordSaving ? 'Memperbarui…' : 'Perbarui password'}
                </button>
              </div>
            </form>
          </div>
        </div>

        <div className="col-lg-5">
          <div className="card card-danger card-outline">
            <div className="card-header">
              <h3 className="card-title"><i className="fas fa-user-slash mr-2 text-danger" />Hapus akun</h3>
            </div>
            <div className="card-body">
              <p className="mb-2">Hapus akun Anda dan akhiri semua sesi yang masih aktif.</p>
              {isSuperAdministrator && (
                <div className="alert alert-warning mb-0">
                  Karena akun Anda memegang jabatan tertinggi, role Super Administrator harus dipindahkan ke pengguna aktif dan terverifikasi terlebih dahulu.
                </div>
              )}
            </div>
            <div className="card-footer">
              <button type="button" className="btn btn-outline-danger" onClick={openDeleteDialog}>Hapus akun saya</button>
            </div>
          </div>
        </div>
      </div>

      {deleteOpen && (
        <div className="vms-modal-backdrop">
          <div className="modal show d-block" role="dialog" aria-modal="true" aria-labelledby="delete-account-title">
            <div className="modal-dialog">
              <form className="modal-content" onSubmit={deleteAccount}>
                <div className="modal-header">
                  <h5 id="delete-account-title" className="modal-title">Konfirmasi hapus akun</h5>
                  <button type="button" className="close" onClick={() => setDeleteOpen(false)} aria-label="Tutup">×</button>
                </div>
                <div className="modal-body">
                  {deleteError && <div className="alert alert-danger">{deleteError}</div>}
                  <p>Tindakan ini akan menghapus akun Anda. Masukkan password untuk mengonfirmasi.</p>
                  {isSuperAdministrator && (
                    <div className="form-group">
                      <label htmlFor="role-recipient">Pindahkan role Super Administrator kepada</label>
                      <select id="role-recipient" className="form-control" required value={recipientId} disabled={recipientsLoading || recipients.length === 0} onChange={(event) => setRecipientId(event.target.value)}>
                        <option value="">{recipientsLoading ? 'Memuat pengguna…' : 'Pilih pengguna penerima'}</option>
                        {recipients.map((recipient) => (
                          <option value={recipient.id} key={recipient.id}>{recipient.name} (@{recipient.username})</option>
                        ))}
                      </select>
                      {!recipientsLoading && recipients.length === 0 && <small className="form-text text-danger">Belum ada pengguna aktif dan terverifikasi yang dapat menerima role ini.</small>}
                    </div>
                  )}
                  <div className="form-group mb-0">
                    <label htmlFor="delete-account-password">Password saat ini</label>
                    <input id="delete-account-password" type="password" autoComplete="current-password" className="form-control" required value={deletePassword} onChange={(event) => setDeletePassword(event.target.value)} />
                  </div>
                </div>
                <div className="modal-footer justify-content-between">
                  <button type="button" className="btn btn-default" onClick={() => setDeleteOpen(false)} disabled={deleteSaving}>Batal</button>
                  <button type="submit" className="btn btn-danger" disabled={!backendReady || deleteSaving || (isSuperAdministrator && (!recipientId || recipientsLoading))}>
                    {deleteSaving ? 'Menghapus…' : 'Konfirmasi hapus akun'}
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

export default ProfileSettings
