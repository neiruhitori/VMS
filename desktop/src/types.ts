export type DashboardUser = {
  id: string
  name: string
  username: string
  email: string
  roles?: { id: string; name: string; slug: string }[]
  permissions?: string[]
  menus?: MenuSummary[]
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

export type MenuSummary = {
  id: string
  name: string
  slug: string
  is_system: boolean
  is_active: boolean
  sort_order: number
}

export type MenuDefinition = MenuSummary & {
  permissions: UserPermission[]
  has_non_super_admin_assignments: boolean
}

export type UserRole = {
  id: string
  name: string
  slug: string
}
