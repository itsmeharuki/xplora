/**
 * Small JSON POST helper that mirrors Laravel's CSRF handling
 * (XSRF-TOKEN cookie → X-XSRF-TOKEN header), used by the mini-game
 * which talks to the server in place without a full page visit.
 */
export async function postJson<T>(url: string, data: unknown): Promise<T> {
    const cookie = document.cookie
        .split('; ')
        .find((entry) => entry.startsWith('XSRF-TOKEN='));

    const token = cookie ? decodeURIComponent(cookie.split('=')[1] ?? '') : '';

    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': token,
        },
        body: JSON.stringify(data),
        credentials: 'same-origin',
    });

    if (!response.ok) {
        let message = 'Request failed. Please try again.';

        try {
            const payload = (await response.json()) as { message?: string; errors?: Record<string, string[]> };

            if (payload.message && response.status !== 422) {
                message = payload.message;
            }
        } catch {
            // Keep the default message when the body is not JSON.
        }

        throw new Error(message);
    }

    return (await response.json()) as T;
}
