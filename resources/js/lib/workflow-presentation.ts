/** Presentation-only helpers. The server remains authoritative. */
export function cameraFailure(name: string): string {
    if (name === 'NotAllowedError' || name === 'SecurityError') return 'Camera access is blocked. Allow camera access in your browser settings, then try again.';
    if (name === 'NotFoundError' || name === 'OverconstrainedError') return 'No matching camera found. Connect a camera or select Automatic selection.';
    if (name === 'NotReadableError' || name === 'AbortError') return 'Camera is busy or unavailable. Close other camera apps and try again.';
    return 'Could not start the camera. Try again, or upload a QR ticket image.';
}
export function showNavigationItems(collapsed: boolean, mobile: boolean, expanded: boolean, active: boolean): boolean {
    return (collapsed && !mobile) || expanded || active;
}
export function registrationStep(step: 0 | 1 | 2, internal: boolean): number {
    return internal || step === 0 ? step : step + 1;
}
/** Match the server's phone format, without claiming the number is active. */
export function validContactNumber(value: string): boolean {
    return value.length >= 7 && value.length <= 40 && /^\+?[0-9(). -]+$(?![\s\S])/.test(value) && value.replace(/[^0-9]/g, '').length >= 7;
}

/** Conservative browser preview only. PDF generation uses actual embedded font metrics. */
export function previewNameSize(name: string, maxSize: number, maxWidth: number): number {
    const characters = Math.max(1, Array.from(name).length);
    return Math.min(maxSize, maxWidth / (characters * 0.75));
}
