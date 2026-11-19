/**
 * Updates or creates the <meta name="csrf-token"> tag in the document head.
 */
export function setCsrfToken(token: string): void {
    if (typeof document === 'undefined' || !token) {
        return;
    }
    let meta = document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null;
    if (!meta) {
        meta = document.createElement('meta');
        meta.name = 'csrf-token';
        document.head.appendChild(meta);
    }
    meta.setAttribute('content', token);
}

/**
 * Retrieve Laravel CSRF token from document meta tag or Inertia initial page dataset.
 * Note: Does NOT use encrypted XSRF-TOKEN cookie because Laravel X-CSRF-TOKEN expects unencrypted session token.
 */
export function getCsrfToken(): string {
    if (typeof document === 'undefined') {
        return '';
    }

    const meta = document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null;
    if (meta?.content && meta.content.trim().length > 0) {
        return meta.content.trim();
    }

    // Check Inertia initial page dataset if meta tag is missing or empty
    const appEl = document.getElementById('app');
    if (appEl?.dataset?.page) {
        try {
            const pageData = JSON.parse(appEl.dataset.page);
            const token = pageData?.props?.csrf_token;
            if (typeof token === 'string' && token.trim().length > 0) {
                setCsrfToken(token.trim());
                return token.trim();
            }
        } catch {
            // ignore JSON parse errors
        }
    }

    return '';
}

/**
 * Fetch a fresh CSRF token from Laravel session (/csrf-token), update the meta tag, and return it.
 */
export async function refreshCsrfToken(): Promise<string> {
    if (typeof window === 'undefined') {
        return '';
    }

    try {
        const response = await fetch('/csrf-token', {
            method: 'GET',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'include',
            cache: 'no-store',
        });

        if (response.ok) {
            const data = (await response.json()) as { csrf_token?: string };
            if (typeof data.csrf_token === 'string' && data.csrf_token.trim().length > 0) {
                const freshToken = data.csrf_token.trim();
                setCsrfToken(freshToken);
                return freshToken;
            }
        }
    } catch {
        // network or server error, fallback to current token
    }

    return getCsrfToken();
}
