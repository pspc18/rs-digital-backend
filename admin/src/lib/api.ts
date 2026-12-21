const API_BASE = import.meta.env.VITE_API_BASE_URL || '/api/v1';

export function getAdminToken(): string | null {
  return localStorage.getItem('rs_admin_token');
}

export function setAdminToken(token: string | null): void {
  if (token) {
    localStorage.setItem('rs_admin_token', token);
  } else {
    localStorage.removeItem('rs_admin_token');
  }
}

export async function adminApi<T>(path: string, options: RequestInit = {}): Promise<T> {
  const token = getAdminToken();
  const res = await fetch(`${API_BASE}${path}`, {
    ...options,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...(options.headers || {}),
    },
  });

  const json = await res.json().catch(() => ({}));
  if (!res.ok || json.success === false) {
    throw new Error(json.message || `API Error (${res.status})`);
  }
  return json.data as T;
}
