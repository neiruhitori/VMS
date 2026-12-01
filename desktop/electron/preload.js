import { contextBridge, ipcRenderer } from 'electron'

contextBridge.exposeInMainWorld('vms', {
  getStatus() {
    return ipcRenderer.invoke('app:get-status')
  },
})
