import { zodResolver } from '@hookform/resolvers/zod'
import axios from 'axios'
import { Building2, CheckCircle2, Eye, EyeOff, LoaderCircle, XCircle } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import AdminDashboard from './AdminDashboard'
import { api, apiError, prepareCsrf } from './lib/api'
import type { DashboardUser } from './types'

const passwordRules = z.string().min(8, 'Password minimal 8 karakter')
const loginSchema = z.object({
  username: z.string().trim().min(1, 'Username wajib diisi'),
  password: z.string().min(1, 'Password wajib diisi'),
})
const setupSchema = z.object({
  name: z.string().trim().min(1, 'Nama wajib diisi'),
  username: z.string().trim().min(3, 'Username minimal 3 karakter'),
  email: z.string().email('Alamat email tidak valid'),
  password: passwordRules,
  password_confirmation: z.string(),
}).refine((value) => value.password === value.password_confirmation, {
  path: ['password_confirmation'],
  message: 'Konfirmasi password tidak sama',
})
const emailSchema = z.object({ email: z.string().email('Alamat email tidak valid') })
const otpSchema = z.object({
  code: z.string().regex(/^\d{6}$/, 'Masukkan 6 digit kode OTP'),
})
const resetSchema = z.object({
  email: z.string().email('Alamat email tidak valid'),
  password: passwordRules,
  password_confirmation: z.string(),
}).refine((value) => value.password === value.password_confirmation, {
  path: ['password_confirmation'],
  message: 'Konfirmasi password tidak sama',
})

type LoginValues = z.infer<typeof loginSchema>
type SetupValues = z.infer<typeof setupSchema>
type EmailValues = z.infer<typeof emailSchema>
type OtpValues = z.infer<typeof otpSchema>
type ResetValues = z.infer<typeof resetSchema>
type Screen = 'setup' | 'login' | 'activation' | 'otp' | 'forgot' | 'reset' | 'dashboard'
type CurrentUser = DashboardUser

const inputClass = 'h-11 w-full rounded-lg border border-slate-300 px-3 text-sm outline-none transition focus:border-blue-600 focus:ring-3 focus:ring-blue-100 disabled:bg-slate-100'

function App() {
  const resetTokenFromUrl = window.location.pathname.match(/^\/password-reset\/([^/]+)/)?.[1] ?? ''
  const [screen, setScreen] = useState<Screen>(resetTokenFromUrl ? 'reset' : 'login')
  const [backendReady, setBackendReady] = useState(false)
  const [showPassword, setShowPassword] = useState(false)
  const [message, setMessage] = useState('')
  const [errorMessage, setErrorMessage] = useState('')
  const [loading, setLoading] = useState(false)
  const [otpResending, setOtpResending] = useState(false)
  const [activationResending, setActivationResending] = useState(false)
  const [otpChallengeId, setOtpChallengeId] = useState('')
  const [otpSecondsLeft, setOtpSecondsLeft] = useState(0)
  const [activationEmail, setActivationEmail] = useState('')
  const [activationUserId, setActivationUserId] = useState('')
  const [activationStatusToken, setActivationStatusToken] = useState('')
  const [activationSecondsLeft, setActivationSecondsLeft] = useState(0)
  const [resetToken] = useState(resetTokenFromUrl)
  const [currentUser, setCurrentUser] = useState<CurrentUser | null>(null)

  const loginForm = useForm<LoginValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { username: '', password: '' },
  })
  const setupForm = useForm<SetupValues>({
    resolver: zodResolver(setupSchema),
    defaultValues: { name: '', username: '', email: '', password: '', password_confirmation: '' },
  })
  const emailForm = useForm<EmailValues>({
    resolver: zodResolver(emailSchema),
    defaultValues: { email: '' },
  })
  const otpForm = useForm<OtpValues>({
    resolver: zodResolver(otpSchema),
    defaultValues: { code: '' },
  })
  const resetForm = useForm<ResetValues>({
    resolver: zodResolver(resetSchema),
    defaultValues: {
      email: new URLSearchParams(window.location.search).get('email') ?? '',
      password: '',
      password_confirmation: '',
    },
  })

  const otpCooldownActive = otpSecondsLeft > 0
  const activationCooldownActive = activationSecondsLeft > 0
  useEffect(() => {
    if (screen !== 'otp' || !otpCooldownActive) return

    const timer = window.setInterval(() => {
      setOtpSecondsLeft((remaining) => Math.max(0, remaining - 1))
    }, 1000)
    return () => window.clearInterval(timer)
  }, [screen, otpCooldownActive])

  useEffect(() => {
    if (screen !== 'activation' || !activationCooldownActive) return

    const timer = window.setInterval(() => {
      setActivationSecondsLeft((remaining) => Math.max(0, remaining - 1))
    }, 1000)
    return () => window.clearInterval(timer)
  }, [screen, activationCooldownActive])

  useEffect(() => {
    if (screen !== 'activation' || !activationUserId || !activationStatusToken) return

    let active = true
    let checking = false
    const checkVerification = async () => {
      if (checking) return
      checking = true
      try {
        const response = await api.get<{ verified: boolean }>(`/api/activation/status/${activationUserId}`, {
          params: { token: activationStatusToken },
        })
        if (active && response.data.verified) {
          setActivationStatusToken('')
          setScreen('login')
          setMessage('Email berhasil diverifikasi. Silakan masuk dengan akun Anda.')
        }
      } catch {
        // Keep checking; the email link may not have been opened yet.
      } finally {
        checking = false
      }
    }

    void checkVerification()
    const timer = window.setInterval(() => void checkVerification(), 3000)
    return () => {
      active = false
      window.clearInterval(timer)
    }
  }, [screen, activationUserId, activationStatusToken])

  useEffect(() => {
    let active = true
    let initialStateChecked = false
    let checkingInitialState = false

    const checkBackend = async () => {
      try {
        await api.get('/api/health')
        if (!active) return
        setBackendReady(true)

        if (!initialStateChecked && !checkingInitialState && !resetTokenFromUrl) {
          checkingInitialState = true
          try {
            try {
              const response = await api.get('/api/user')
              if (!active) return
              await prepareCsrf()
              if (!active) return
              setCurrentUser(response.data)
              setScreen('dashboard')
              initialStateChecked = true
              return
            } catch (error) {
              const status = axios.isAxiosError(error) ? error.response?.status : undefined
              if (status === 403 || status === 409) {
                await prepareCsrf()
                await api.post('/api/logout')
              } else if (status !== 401) {
                throw error
              }
            }

            const response = await api.get('/api/setup/status')
            if (!active) return
            setScreen(response.data.setup_required ? 'setup' : 'login')
            initialStateChecked = true
          } finally {
            checkingInitialState = false
          }
        }
      } catch {
        if (!active) return
        setBackendReady(false)
      }
    }

    void checkBackend()
    const timer = window.setInterval(() => void checkBackend(), 3000)
    return () => {
      active = false
      window.clearInterval(timer)
    }
  }, [resetTokenFromUrl])

  const clearAlerts = () => {
    setMessage('')
    setErrorMessage('')
  }

  const submitSetup = async (values: SetupValues) => {
    setLoading(true)
    clearAlerts()
    try {
      await prepareCsrf()
      const response = await api.post('/api/setup', values)
      setActivationEmail(response.data.email)
      setActivationUserId(response.data.user_id)
      setActivationStatusToken(response.data.activation_status_token)
      setActivationSecondsLeft(response.data.resend_after)
      setMessage(response.data.message)
      setScreen('activation')
    } catch (error) {
      setErrorMessage(apiError(error, 'First Run Setup gagal. Periksa log Laravel untuk detailnya.'))
    } finally {
      setLoading(false)
    }
  }

  const submitLogin = async (values: LoginValues) => {
    setLoading(true)
    clearAlerts()
    try {
      await prepareCsrf()
      const response = await api.post('/api/login', values)
      if (response.status === 202 && response.data.status === 'otp_required') {
        otpForm.reset()
        setOtpChallengeId(response.data.challenge_id)
        setOtpSecondsLeft(response.data.resend_after)
        setMessage('Kode OTP telah dikirim ke email terdaftar. Kode berlaku 3 menit.')
        setScreen('otp')
      }
    } catch (error) {
      if (
        axios.isAxiosError(error)
        && error.response?.status === 409
        && error.response.data?.status === 'activation_required'
      ) {
        setActivationEmail(error.response.data.email)
        setActivationUserId(error.response.data.user_id)
        setActivationStatusToken(error.response.data.activation_status_token)
        setActivationSecondsLeft(error.response.data.resend_after)
        setMessage(error.response.data.message)
        setScreen('activation')
      } else {
        setErrorMessage(apiError(error, 'Tidak dapat terhubung ke server Laravel.'))
      }
    } finally {
      setLoading(false)
    }
  }

  const verifyOtp = async ({ code }: OtpValues) => {
    setLoading(true)
    clearAlerts()
    try {
      await prepareCsrf()
      await api.post('/api/login/verify-otp', {
        challenge_id: otpChallengeId,
        code,
      })
      // OTP verification regenerates the Laravel session and its CSRF token.
      await prepareCsrf()
      const currentUserResponse = await api.get('/api/user')
      setCurrentUser(currentUserResponse.data)
      setOtpChallengeId('')
      setOtpSecondsLeft(0)
      setScreen('dashboard')
    } catch (error) {
      setErrorMessage(apiError(error, 'Verifikasi OTP gagal.'))
    } finally {
      setLoading(false)
    }
  }

  const resendOtp = async () => {
    setOtpResending(true)
    clearAlerts()
    try {
      await prepareCsrf()
      const response = await api.post('/api/login/resend-otp', {
        challenge_id: otpChallengeId,
      })
      otpForm.reset()
      setOtpSecondsLeft(response.data.resend_after)
      setMessage('Kode OTP baru telah dikirim ke email Anda.')
    } catch (error) {
      if (axios.isAxiosError(error) && typeof error.response?.data?.retry_after === 'number') {
        setOtpSecondsLeft(error.response.data.retry_after)
      }
      setErrorMessage(apiError(error, 'Kode OTP tidak dapat dikirim ulang.'))
    } finally {
      setOtpResending(false)
    }
  }

  const resendActivation = async () => {
    setActivationResending(true)
    clearAlerts()
    try {
      await prepareCsrf()
      const response = await api.post('/api/activation/resend', { email: activationEmail })
      setActivationSecondsLeft(response.data.resend_after)
      setMessage(response.data.message)
    } catch (error) {
      if (axios.isAxiosError(error) && typeof error.response?.data?.retry_after === 'number') {
        setActivationSecondsLeft(error.response.data.retry_after)
      }
      setErrorMessage(apiError(error, 'Tautan aktivasi tidak dapat dikirim.'))
    } finally {
      setActivationResending(false)
    }
  }

  const requestReset = async ({ email }: EmailValues) => {
    setLoading(true)
    clearAlerts()
    try {
      await prepareCsrf()
      await api.post('/api/forgot-password', { email })
      setMessage('Jika email terdaftar, tautan reset password telah dikirim.')
    } catch (error) {
      setErrorMessage(apiError(error, 'Permintaan reset password gagal dikirim.'))
    } finally {
      setLoading(false)
    }
  }

  const resetPassword = async (values: ResetValues) => {
    setLoading(true)
    clearAlerts()
    try {
      await prepareCsrf()
      await api.post('/api/reset-password', { ...values, token: resetToken })
      setMessage('Password berhasil diperbarui. Silakan masuk dengan password baru.')
      setScreen('login')
      window.history.replaceState({}, '', '/')
    } catch (error) {
      setErrorMessage(apiError(error, 'Reset password gagal. Tautan mungkin kedaluwarsa.'))
    } finally {
      setLoading(false)
    }
  }

  const logout = async () => {
    setLoading(true)
    try {
      await api.post('/api/logout')
      setCurrentUser(null)
      setScreen('login')
      clearAlerts()
    } catch (error) {
      setErrorMessage(apiError(error, 'Logout gagal.'))
    } finally {
      setLoading(false)
    }
  }

  const accountDeleted = () => {
    setCurrentUser(null)
    setScreen('login')
    setMessage('Akun berhasil dihapus.')
    setErrorMessage('')
  }

  const requireEmailActivation = async (
    email: string,
    resendAfter: number,
    activationMessage: string,
    userId: string,
    statusToken: string,
  ) => {
    setCurrentUser(null)
    setActivationEmail(email)
    setActivationUserId(userId)
    setActivationStatusToken(statusToken)
    setActivationSecondsLeft(resendAfter)
    setMessage(activationMessage)
    setErrorMessage('')
    setScreen('activation')
  }

  const submitButton = (label: string) => (
    <button
      type="submit"
      disabled={!backendReady || loading}
      className="flex h-11 w-full items-center justify-center rounded-lg bg-blue-600 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:bg-slate-300"
    >
      {loading ? <LoaderCircle className="animate-spin" size={19} /> : label}
    </button>
  )

  const field = (label: string, name: keyof SetupValues, type = 'text', autoComplete?: string) => (
    <div key={name}>
      <label className="mb-1.5 block text-sm font-medium text-slate-700" htmlFor={name}>{label}</label>
      <input id={name} type={type} autoComplete={autoComplete} disabled={!backendReady || loading} className={inputClass} {...setupForm.register(name)} />
      {setupForm.formState.errors[name] && (
        <p className="mt-1 text-xs text-red-600">{setupForm.formState.errors[name]?.message}</p>
      )}
    </div>
  )
  const otpCountdown = `${String(Math.floor(otpSecondsLeft / 60)).padStart(2, '0')}:${String(otpSecondsLeft % 60).padStart(2, '0')}`
  const activationCountdown = `${String(Math.floor(activationSecondsLeft / 60)).padStart(2, '0')}:${String(activationSecondsLeft % 60).padStart(2, '0')}`

  if (screen === 'dashboard' && currentUser) {
    return (
      <AdminDashboard
        user={currentUser}
        backendReady={backendReady}
        onLogout={() => void logout()}
        onAccountDeleted={accountDeleted}
        onUserUpdated={setCurrentUser}
        onActivationRequired={requireEmailActivation}
      />
    )
  }

  return (
    <main className="auth-screen bg-slate-100 p-6">
      <section className={`w-full rounded-2xl border border-slate-200 bg-white p-8 shadow-xl shadow-slate-200/60 ${screen === 'setup' ? 'max-w-lg' : 'max-w-md'}`}>
        <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-xl bg-blue-600 text-white">
          <Building2 size={28} />
        </div>
        <h1 className="mt-5 text-center text-2xl font-semibold text-slate-900">Village Management System</h1>
        <p className="mt-2 text-center text-sm text-slate-500">
          {screen === 'setup' ? 'Buat akun Super Administrator pertama.' :
            screen === 'activation' ? 'Konfirmasi email untuk mengaktifkan akun.' :
              screen === 'otp' ? 'Masukkan kode verifikasi yang dikirim ke email Anda.' :
              screen === 'forgot' ? 'Kami akan mengirim tautan pemulihan ke email Anda.' :
                screen === 'reset' ? 'Atur password baru untuk akun Anda.' : 'Masuk menggunakan akun pengguna VMS.'}
        </p>

        {screen === 'setup' && (
          <form className="mt-7 space-y-4" onSubmit={setupForm.handleSubmit(submitSetup)}>
            {field('Nama lengkap', 'name', 'text', 'name')}
            {field('Username', 'username', 'text', 'username')}
            {field('Email pemulihan', 'email', 'email', 'email')}
            {field('Password', 'password', 'password', 'new-password')}
            {field('Konfirmasi password', 'password_confirmation', 'password', 'new-password')}
            {errorMessage && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{errorMessage}</p>}
            {submitButton('Buat administrator')}
          </form>
        )}

        {screen === 'login' && (
          <form className="mt-7 space-y-4" onSubmit={loginForm.handleSubmit(submitLogin)}>
            <div>
              <label className="mb-1.5 block text-sm font-medium text-slate-700" htmlFor="username">Username</label>
              <input id="username" autoComplete="username" disabled={!backendReady || loading} className={inputClass} {...loginForm.register('username')} />
              {loginForm.formState.errors.username && <p className="mt-1 text-xs text-red-600">{loginForm.formState.errors.username.message}</p>}
            </div>
            <div>
              <label className="mb-1.5 block text-sm font-medium text-slate-700" htmlFor="password">Password</label>
              <div className="relative">
                <input id="password" type={showPassword ? 'text' : 'password'} autoComplete="current-password" disabled={!backendReady || loading} className={`${inputClass} pr-11`} {...loginForm.register('password')} />
                <button type="button" onClick={() => setShowPassword((visible) => !visible)} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" aria-label={showPassword ? 'Sembunyikan password' : 'Tampilkan password'}>
                  {showPassword ? <EyeOff size={18} /> : <Eye size={18} />}
                </button>
              </div>
              {loginForm.formState.errors.password && <p className="mt-1 text-xs text-red-600">{loginForm.formState.errors.password.message}</p>}
            </div>
            {message && <p className="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{message}</p>}
            {errorMessage && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{errorMessage}</p>}
            {submitButton('Masuk')}
            <button type="button" onClick={() => { clearAlerts(); setScreen('forgot') }} className="w-full text-center text-sm font-medium text-blue-700 hover:text-blue-800">
              Lupa password?
            </button>
          </form>
        )}

        {screen === 'activation' && (
          <div className="mt-7 space-y-4">
            <div className="rounded-xl bg-slate-50 p-4 text-center">
              <p className="text-sm text-slate-600">Tautan aktivasi dikirim ke:</p>
              <p className="mt-1 font-semibold text-slate-900">{activationEmail}</p>
              <p className="mt-2 text-sm text-slate-500">Buka email tersebut, klik tautan aktivasi, lalu kembali ke aplikasi untuk login.</p>
            </div>
            {message && <p className="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{message}</p>}
            {errorMessage && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{errorMessage}</p>}
            <button type="button" onClick={resendActivation} disabled={!backendReady || activationResending || activationCooldownActive} className="flex h-11 w-full items-center justify-center gap-2 rounded-lg border border-blue-200 text-sm font-semibold text-blue-700 transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:border-slate-200 disabled:text-slate-400">
              {activationResending
                ? <><LoaderCircle className="animate-spin" size={16} /> Mengirim email...</>
                : activationCooldownActive
                  ? <><LoaderCircle className="animate-spin" size={16} /> Kirim ulang email dalam {activationCountdown}</>
                  : 'Kirim ulang email aktivasi'}
            </button>
            <button type="button" onClick={() => { clearAlerts(); setScreen('login') }} className="w-full text-center text-sm font-medium text-slate-600">Saya sudah aktivasi, lanjut ke login</button>
          </div>
        )}

        {screen === 'otp' && (
          <form className="mt-7 space-y-4" onSubmit={otpForm.handleSubmit(verifyOtp)}>
            <div>
              <label className="mb-1.5 block text-sm font-medium text-slate-700" htmlFor="otp-code">Kode OTP</label>
              <input id="otp-code" type="text" inputMode="numeric" autoComplete="one-time-code" maxLength={6} disabled={!backendReady || loading} className={inputClass} {...otpForm.register('code')} />
              {otpForm.formState.errors.code && <p className="mt-1 text-xs text-red-600">{otpForm.formState.errors.code.message}</p>}
            </div>
            {message && <p className="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{message}</p>}
            {errorMessage && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{errorMessage}</p>}
            {submitButton('Verifikasi dan masuk')}
            <button type="button" onClick={resendOtp} disabled={!backendReady || loading || otpResending || otpCooldownActive || !otpChallengeId} className="flex w-full items-center justify-center gap-2 text-center text-sm font-medium text-blue-700 disabled:text-slate-400">
              {otpResending
                ? <><LoaderCircle className="animate-spin" size={15} /> Mengirim kode...</>
                : otpCooldownActive
                  ? <><LoaderCircle className="animate-spin" size={15} /> Kirim ulang OTP dalam {otpCountdown}</>
                  : 'Kirim ulang kode OTP'}
            </button>
            <button type="button" onClick={() => { clearAlerts(); setOtpChallengeId(''); setOtpSecondsLeft(0); setScreen('login') }} className="w-full text-center text-sm font-medium text-slate-600">Batalkan dan login ulang</button>
          </form>
        )}

        {screen === 'forgot' && (
          <form className="mt-7 space-y-4" onSubmit={emailForm.handleSubmit(requestReset)}>
            <div>
              <label className="mb-1.5 block text-sm font-medium text-slate-700" htmlFor="recovery-email">Email pemulihan</label>
              <input id="recovery-email" type="email" autoComplete="email" disabled={!backendReady || loading} className={inputClass} {...emailForm.register('email')} />
              {emailForm.formState.errors.email && <p className="mt-1 text-xs text-red-600">{emailForm.formState.errors.email.message}</p>}
            </div>
            {message && <p className="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{message}</p>}
            {errorMessage && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{errorMessage}</p>}
            {submitButton('Kirim tautan reset')}
            <button type="button" onClick={() => { clearAlerts(); setScreen('login') }} className="w-full text-center text-sm font-medium text-blue-700">Kembali ke login</button>
          </form>
        )}

        {screen === 'reset' && (
          <form className="mt-7 space-y-4" onSubmit={resetForm.handleSubmit(resetPassword)}>
            <div>
              <label className="mb-1.5 block text-sm font-medium text-slate-700" htmlFor="reset-email">Email</label>
              <input id="reset-email" type="email" disabled={!backendReady || loading} className={inputClass} {...resetForm.register('email')} />
              {resetForm.formState.errors.email && <p className="mt-1 text-xs text-red-600">{resetForm.formState.errors.email.message}</p>}
            </div>
            <div>
              <label className="mb-1.5 block text-sm font-medium text-slate-700" htmlFor="new-password">Password baru</label>
              <input id="new-password" type="password" autoComplete="new-password" disabled={!backendReady || loading} className={inputClass} {...resetForm.register('password')} />
              {resetForm.formState.errors.password && <p className="mt-1 text-xs text-red-600">{resetForm.formState.errors.password.message}</p>}
            </div>
            <div>
              <label className="mb-1.5 block text-sm font-medium text-slate-700" htmlFor="new-password-confirmation">Konfirmasi password baru</label>
              <input id="new-password-confirmation" type="password" autoComplete="new-password" disabled={!backendReady || loading} className={inputClass} {...resetForm.register('password_confirmation')} />
              {resetForm.formState.errors.password_confirmation && <p className="mt-1 text-xs text-red-600">{resetForm.formState.errors.password_confirmation.message}</p>}
            </div>
            {errorMessage && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{errorMessage}</p>}
            {message && <p className="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-700">{message}</p>}
            {submitButton('Simpan password baru')}
          </form>
        )}

        <p className={`mt-5 flex items-center justify-center gap-1.5 text-center text-xs ${backendReady ? 'text-emerald-600' : 'text-red-600'}`}>
          {backendReady ? <CheckCircle2 size={14} /> : <XCircle size={14} />}
          Server dan database
        </p>
      </section>
    </main>
  )
}

export default App
