import { app, BrowserWindow, dialog, Menu, ipcMain } from 'electron'
import { copyFileSync, createReadStream, existsSync, mkdirSync, readdirSync, statSync } from 'node:fs'
import { createServer, get as httpGet } from 'node:http'
import { get as httpsGet } from 'node:https'
import { spawn } from 'node:child_process'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { getApiBaseUrl, usesLocalApi } from '../api.config.js'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const isDevelopment = !app.isPackaged
const usesLocalBackend = usesLocalApi(isDevelopment)
const host = '127.0.0.1'
const frontendPort = 5173
const backendPort = 8000
const frontendUrl = `http://${host}:${frontendPort}`
const backendUrl = getApiBaseUrl(isDevelopment)
let laravelProcess = null
let laravelProcessError = ''
let laravelProcessExit = null
let frontendServer = null

function getLaragonRoot() {
  return process.env.VMS_LARAGON_PATH
    ? path.resolve(process.env.VMS_LARAGON_PATH)
    : 'D:\\laragon'
}

function getBackendDirectory() {
  if (process.env.VMS_BACKEND_PATH) return path.resolve(process.env.VMS_BACKEND_PATH)
  if (isDevelopment) return path.resolve(__dirname, '..', '..', 'backend')

  return path.join(process.resourcesPath, 'backend')
}

function getEnvironmentDirectory(backendDirectory) {
  if (process.env.VMS_ENV_PATH) return path.resolve(process.env.VMS_ENV_PATH)
  if (isDevelopment || process.env.VMS_BACKEND_PATH) return backendDirectory

  return path.join(getLaragonRoot(), 'www', 'VMS', 'backend')
}

function getStorageDirectory(backendDirectory) {
  if (process.env.VMS_STORAGE_PATH) return path.resolve(process.env.VMS_STORAGE_PATH)
  if (isDevelopment) return path.join(backendDirectory, 'storage')

  return path.join(app.getPath('userData'), 'laravel-storage')
}

function getBootstrapDirectory(backendDirectory) {
  if (process.env.VMS_BOOTSTRAP_PATH) return path.resolve(process.env.VMS_BOOTSTRAP_PATH)
  if (isDevelopment) return path.join(backendDirectory, 'bootstrap')

  return path.join(app.getPath('userData'), 'laravel-bootstrap')
}

function getPhpExecutable() {
  if (process.env.VMS_PHP_PATH) {
    const executable = path.resolve(process.env.VMS_PHP_PATH)
    if (!existsSync(executable)) {
      throw new Error(`PHP tidak ditemukan di VMS_PHP_PATH: ${process.env.VMS_PHP_PATH}`)
    }

    return executable
  }

  const phpDirectory = path.join(getLaragonRoot(), 'bin', 'php')
  if (!existsSync(phpDirectory)) {
    throw new Error(`Folder PHP Laragon tidak ditemukan: ${phpDirectory}`)
  }

  const versions = readdirSync(phpDirectory, { withFileTypes: true })
    .filter((entry) => entry.isDirectory())
    .map((entry) => {
      const version = entry.name.match(/^php-(\d+)\.(\d+)\.(\d+)/i)
      if (!version) return null

      return {
        directory: entry.name,
        major: Number(version[1]),
        minor: Number(version[2]),
        patch: Number(version[3]),
      }
    })
    .filter((version) => version !== null && version.major === 8 && version.minor >= 3)
    .sort((left, right) => right.major - left.major || right.minor - left.minor || right.patch - left.patch)

  for (const version of versions) {
    const executable = path.join(phpDirectory, version.directory, 'php.exe')
    if (existsSync(executable)) return executable
  }

  throw new Error(`PHP 8.3 atau lebih baru tidak ditemukan di ${phpDirectory}.`)
}

function probeBackend() {
  return new Promise((resolve) => {
    const healthUrl = new URL('/api/health', backendUrl)
    const get = healthUrl.protocol === 'https:' ? httpsGet : httpGet
    const request = get(healthUrl, (response) => {
      let body = ''
      response.setEncoding('utf8')
      response.on('data', (chunk) => { body += chunk })
      response.on('end', () => {
        try {
          const result = JSON.parse(body)
          if (response.statusCode === 200 && result.status === 'ok') {
            resolve('ready')
          } else if (result.status === 'database_unavailable') {
            resolve('database_unavailable')
          } else {
            resolve('unavailable')
          }
        } catch {
          resolve('unavailable')
        }
      })
    })

    request.setTimeout(1000, () => {
      request.destroy()
      resolve('unavailable')
    })
    request.on('error', () => resolve('unavailable'))
  })
}

function startLaravel() {
  const backendDirectory = getBackendDirectory()
  const environmentDirectory = getEnvironmentDirectory(backendDirectory)
  const environmentFile = '.env'
  const publicDirectory = path.join(backendDirectory, 'public')
  const routerFile = path.join(
    backendDirectory,
    'vendor',
    'laravel',
    'framework',
    'src',
    'Illuminate',
    'Foundation',
    'resources',
    'server.php',
  )

  if (!existsSync(path.join(backendDirectory, 'artisan')) || !existsSync(routerFile) || !existsSync(path.join(publicDirectory, 'index.php'))) {
    throw new Error(`Backend Laravel atau dependensinya tidak ditemukan di ${backendDirectory}.`)
  }
  if (!existsSync(path.join(environmentDirectory, environmentFile))) {
    throw new Error(`File ${environmentFile} tidak ditemukan di ${environmentDirectory}. Atur VMS_ENV_PATH ke folder konfigurasi backend.`)
  }

  const phpExecutable = getPhpExecutable()
  const statefulDomains = `${host}:${frontendPort},localhost:${frontendPort},${host}:${backendPort},localhost:${backendPort}`
  const storageDirectory = getStorageDirectory(backendDirectory)
  const bootstrapDirectory = getBootstrapDirectory(backendDirectory)
  for (const directory of ['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs']) {
    mkdirSync(path.join(storageDirectory, directory), { recursive: true })
  }
  mkdirSync(path.join(bootstrapDirectory, 'cache'), { recursive: true })
  if (!isDevelopment) {
    const providersFile = path.join(backendDirectory, 'bootstrap', 'providers.php')
    if (!existsSync(providersFile)) {
      throw new Error(`Daftar service provider Laravel tidak ditemukan: ${providersFile}`)
    }

    copyFileSync(providersFile, path.join(bootstrapDirectory, 'providers.php'))
  }

  try {
    laravelProcess = spawn(
      phpExecutable,
      ['-S', `${host}:${backendPort}`, routerFile],
      {
        cwd: publicDirectory,
        env: {
          ...process.env,
          FRONTEND_URL: frontendUrl,
          SANCTUM_STATEFUL_DOMAINS: statefulDomains,
          VMS_ENV_PATH: environmentDirectory,
          VMS_ENV_FILE: environmentFile,
          VMS_STORAGE_PATH: storageDirectory,
          VMS_BOOTSTRAP_PATH: bootstrapDirectory,
        },
        stdio: ['ignore', 'ignore', 'pipe'],
        windowsHide: true,
      },
    )
  } catch (error) {
    throw new Error(`Laravel tidak dapat dijalankan menggunakan ${phpExecutable}: ${error.message}`)
  }

  // PHP's built-in server writes normal startup and request messages to stderr.
  // Treat only a process spawn error as a startup failure; readiness is checked
  // by probing /api/health below.
  laravelProcess.once('error', (error) => {
    laravelProcessError = error.message
  })
  laravelProcess.once('exit', (code, signal) => {
    laravelProcessExit = { code, signal }
  })
}

async function ensureLaravelReady() {
  const initialStatus = await probeBackend()
  if (initialStatus === 'ready') return

  if (usesLocalBackend && initialStatus !== 'database_unavailable') {
    startLaravel()
  }

  let databaseUnavailable = initialStatus === 'database_unavailable'
  const deadline = Date.now() + 30000

  while (Date.now() < deadline) {
    const status = await probeBackend()
    if (status === 'ready') return
    if (status === 'database_unavailable') databaseUnavailable = true
    if (laravelProcessError) {
      throw new Error(`Laravel gagal dijalankan:\n${laravelProcessError}`)
    }
    if (laravelProcessExit) {
      throw new Error(`Server Laravel berhenti sebelum siap (exit ${laravelProcessExit.code ?? laravelProcessExit.signal}).`)
    }
    await new Promise((resolve) => setTimeout(resolve, 500))
  }

  if (databaseUnavailable) {
    throw new Error(usesLocalBackend
      ? 'Database tidak dapat diakses. Pastikan MySQL Laragon aktif dan database db_village tersedia.'
      : `Database pada API ${backendUrl} tidak dapat diakses.`)
  }

  throw new Error(usesLocalBackend
    ? 'Server Laravel tidak siap dalam 30 detik. Periksa PHP Laragon dan konfigurasi backend.'
    : `API ${backendUrl} tidak merespons dalam 30 detik. Pastikan backend sudah diunggah dan HTTPS aktif.`)
}

function startFrontendServer() {
  const frontendDirectory = path.join(app.getAppPath(), 'dist')
  const indexFile = path.join(frontendDirectory, 'index.html')
  if (!existsSync(indexFile)) {
    throw new Error(`File aplikasi tidak ditemukan: ${indexFile}`)
  }

  const contentTypes = {
    '.css': 'text/css; charset=utf-8',
    '.html': 'text/html; charset=utf-8',
    '.ico': 'image/x-icon',
    '.js': 'text/javascript; charset=utf-8',
    '.json': 'application/json; charset=utf-8',
    '.png': 'image/png',
    '.svg': 'image/svg+xml',
    '.ttf': 'font/ttf',
    '.woff': 'font/woff',
    '.woff2': 'font/woff2',
  }

  return new Promise((resolve, reject) => {
    const server = createServer((request, response) => {
      if (request.method !== 'GET' && request.method !== 'HEAD') {
        response.writeHead(405).end()
        return
      }

      let pathname
      try {
        pathname = decodeURIComponent(new URL(request.url || '/', frontendUrl).pathname)
      } catch {
        response.writeHead(400).end()
        return
      }

      const requestedFile = path.resolve(frontendDirectory, `.${pathname}`)
      const relativePath = path.relative(frontendDirectory, requestedFile)
      if (relativePath.startsWith('..') || path.isAbsolute(relativePath)) {
        response.writeHead(403).end()
        return
      }

      const isFile = existsSync(requestedFile) && statSync(requestedFile).isFile()
      const file = isFile ? requestedFile : path.extname(pathname) ? null : indexFile
      if (!file) {
        response.writeHead(404).end()
        return
      }

      response.setHeader('Content-Type', contentTypes[path.extname(file).toLowerCase()] || 'application/octet-stream')
      response.setHeader('X-Content-Type-Options', 'nosniff')
      response.setHeader('Cache-Control', 'no-cache')
      if (request.method === 'HEAD') {
        response.writeHead(200).end()
        return
      }

      createReadStream(file)
        .on('error', () => {
          if (!response.headersSent) response.writeHead(500)
          response.end()
        })
        .pipe(response)
    })

    server.once('error', reject)
    server.listen(frontendPort, host, () => {
      server.removeListener('error', reject)
      frontendServer = server
      resolve()
    })
  })
}

function createWindow() {
  const window = new BrowserWindow({
    width: 1280,
    height: 800,
    minWidth: 1024,
    minHeight: 700,
    show: false,
    webPreferences: {
      preload: path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: true,
    },
  })

  window.once('ready-to-show', () => window.show())

  void window.loadURL(frontendUrl)
}

function stopManagedServices() {
  if (laravelProcess && laravelProcess.exitCode === null) {
    laravelProcess.kill()
  }
  frontendServer?.close()
}

ipcMain.handle('app:get-status', () => ({
  platform: process.platform,
  backendUrl,
}))

app.whenReady().then(async () => {
  Menu.setApplicationMenu(null)
  if (!isDevelopment) await startFrontendServer()
  await ensureLaravelReady()
  createWindow()

  app.on('activate', () => {
    if (BrowserWindow.getAllWindows().length === 0) createWindow()
  })
}).catch((error) => {
  dialog.showErrorBox('Village Management System tidak dapat dimulai', error.message)
  stopManagedServices()
  app.quit()
})

app.on('window-all-closed', () => {
  if (process.platform !== 'darwin') app.quit()
})

app.on('before-quit', stopManagedServices)
