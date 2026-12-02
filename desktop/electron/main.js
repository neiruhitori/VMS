import { app, BrowserWindow, Menu, ipcMain } from 'electron'
import { spawn } from 'node:child_process'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const isDevelopment = !app.isPackaged
let laravelProcess = null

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

  if (isDevelopment) {
    void window.loadURL('http://127.0.0.1:5173')
  } else {
    void window.loadFile(path.join(app.getAppPath(), 'dist', 'index.html'))
  }
}

function startLaravel() {
  if (!isDevelopment) return

  const backendDirectory = path.resolve(__dirname, '..', '..', 'backend')
  laravelProcess = spawn('php', ['artisan', 'serve', '--host=127.0.0.1', '--port=8000'], {
    cwd: backendDirectory,
    stdio: 'ignore',
    windowsHide: true,
  })
}

ipcMain.handle('app:get-status', () => ({
  platform: process.platform,
  backendUrl: 'http://127.0.0.1:8000',
}))

app.whenReady().then(() => {
  Menu.setApplicationMenu(null)
  startLaravel()
  createWindow()

  app.on('activate', () => {
    if (BrowserWindow.getAllWindows().length === 0) createWindow()
  })
})

app.on('window-all-closed', () => {
  if (process.platform !== 'darwin') app.quit()
})

app.on('before-quit', () => {
  laravelProcess?.kill()
})
