// Fixed same-origin authentication endpoints. Never read or store bearer tokens.
async function request(path, options = {}) {
  const response = await fetch('/_stcms/' + path, {
    ...options,
    credentials: 'same-origin',
    cache: 'no-store',
    redirect: 'error',
    headers: { Accept: 'application/json', ...options.headers },
  });
  const result = await response.json();
  if (!response.ok) {
    const error = new Error(result.error || 'AUTH_REQUEST_FAILED');
    error.status = response.status;
    throw error;
  }
  return result;
}

export const getSession = () => request('session');
export const getProfile = () => request('profile');

export async function login(email, password) {
  const { csrfToken } = await getSession();
  return request('login', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
    body: JSON.stringify({ email, password }),
  });
}

export async function logout() {
  const { csrfToken } = await getSession();
  return request('logout', { method: 'POST', headers: { 'X-CSRF-Token': csrfToken } });
}
