// Retain the existing read API for the toaster and two-factor QR component.
export type ResolvedAppearance = 'light' | 'dark';
export type Appearance = ResolvedAppearance | 'system';

export type UseAppearanceReturn = {
    readonly appearance: Appearance;
    readonly resolvedAppearance: ResolvedAppearance;
};

export function initializeTheme(): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.classList.remove('dark');
    document.documentElement.style.colorScheme = 'light';

    // Old starter-kit preferences must no longer control the interface.
    try {
        window.localStorage.removeItem('appearance');
    } catch {
        // Storage can be unavailable; the light theme is still applied.
    }
    document.cookie = 'appearance=;path=/;max-age=0;SameSite=Lax';
}

export function useAppearance(): UseAppearanceReturn {
    return { appearance: 'light', resolvedAppearance: 'light' };
}
