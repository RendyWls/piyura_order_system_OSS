import type { AppBranding, TenantBranding } from '@/lib/types';

declare global {
    interface Window {
        __APP_BRANDING__?: AppBranding;
        __TENANT_BRANDING__?: LoginTenantBranding | null;
    }
}

export type LoginTenantBranding = Pick<TenantBranding, 'slug' | 'name' | 'tagline' | 'logo_url' | 'icon_version'>;

export function applyTenantIcons(tenant: LoginTenantBranding | null): void {
    const version = tenant?.icon_version;
    const base = tenant ? `/branding/${encodeURIComponent(tenant.slug)}` : null;
    const icon = (size: number) => `${base}/icons/${size}/any.png?v=${encodeURIComponent(version ?? '')}`;
    const favicon = document.getElementById('app-favicon') as HTMLLinkElement | null;
    const shortcut = document.getElementById('app-shortcut-icon') as HTMLLinkElement | null;
    const touch = document.getElementById('app-touch-icon') as HTMLLinkElement | null;
    const manifest = document.getElementById('app-manifest') as HTMLLinkElement | null;
    if (favicon) {
        favicon.href = base && version ? icon(32) : '/favicon.ico';
        favicon.type = base && version ? 'image/png' : 'image/x-icon';
        favicon.sizes.value = base && version ? '32x32' : 'any';
    }
    if (shortcut) shortcut.href = base && version ? icon(32) : '/favicon.ico';
    if (touch) touch.href = base && version ? icon(180) : '/icons/apple-touch-icon.png';
    if (manifest) manifest.href = base ? `${base}/manifest.webmanifest?v=${encodeURIComponent(version ?? '0')}` : '/manifest.json';
}

/** Allow same-origin relative paths and HTTP(S) logo URLs only. */
export function safeLogoUrl(url?: string | null): string | undefined {
    if (!url) {
        return undefined;
    }

    if (url.startsWith('/')) {
        return url;
    }

    try {
        const parsed = new URL(url);
        if (parsed.protocol === 'https:') {
            return url;
        }
        if (parsed.protocol === 'http:' && import.meta.env.DEV) {
            return url;
        }
    } catch {
        return undefined;
    }

    return undefined;
}

const FALLBACK: AppBranding = {
    app_name: 'Simple Order Systems',
    platform_name: 'Piyuralabs',
    show_platform_credit_on_invoice: true,
};

export function getAppBranding(): AppBranding {
    if (typeof window !== 'undefined' && window.__APP_BRANDING__) {
        return window.__APP_BRANDING__;
    }

    return FALLBACK;
}

export function getLoginTenantBranding(): LoginTenantBranding | null {
    if (typeof window !== 'undefined' && window.__TENANT_BRANDING__) {
        return window.__TENANT_BRANDING__;
    }

    return null;
}
