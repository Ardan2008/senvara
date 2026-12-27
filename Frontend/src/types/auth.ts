export type UserRole = 'platform_owner' | 'platform_admin' | 'business_owner'

export interface AuthUser {
  id: number
  name: string
  email: string
  role?: UserRole
  profile_photo_url?: string | null
  created_at?: string | null
}

export interface LoginCredentials {
  email: string
  password: string
}

export interface RegisterCredentials {
  name: string
  email: string
  password: string
  password_confirmation: string
}

export interface AuthResponse {
  user: AuthUser
  access_token: string
  token_type: string
  expires_in: number
}

export interface ProfileResponse {
  status: string
  user: AuthUser
}

export interface UpdateProfilePayload {
  name?: string
  profile_photo?: File
}

export interface ChangePasswordPayload {
  current_password: string
  password: string
  password_confirmation: string
}
