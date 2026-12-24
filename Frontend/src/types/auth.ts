export interface AuthUser {
  id: number
  name: string
  email: string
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
