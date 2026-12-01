export type DashboardUser = {
  id: string
  name: string
  username: string
  email: string
  roles?: { id: string; name: string; slug: string }[]
  permissions?: string[]
}

export type ManagedUser = DashboardUser & {
  is_active: boolean
  email_verified_at: string | null
  direct_permissions?: UserPermission[]
}

export type UserPermission = {
  id: string
  name: string
  slug: string
  module: string
}

export type UserRole = {
  id: string
  name: string
  slug: string
}
