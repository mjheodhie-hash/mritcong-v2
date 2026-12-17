/** Original HSL harmony generator. Published semantic colors still pass server contrast checks. */
export const harmonies = {
    monochromatic: [0],
    analogous: [0, -30, 30],
    complementary: [0, 180],
    'split complementary': [0, 150, 210],
    triadic: [0, 120, 240],
    tetradic: [0, 60, 180, 240],
    square: [0, 90, 180, 270],
} as const;
export type Harmony = keyof typeof harmonies;
export function hslHex(h: number, s: number, l: number): string {
    h = ((h % 360) + 360) % 360;
    s = Math.max(0, Math.min(100, s)) / 100;
    l = Math.max(0, Math.min(100, l)) / 100;
    const a = s * Math.min(l, 1 - l);
    const channel = (n: number) => {
        const k = (n + h / 30) % 12;
        return Math.round(255 * (l - a * Math.max(-1, Math.min(k - 3, 9 - k, 1)))).toString(16).padStart(2, '0');
    };
    return ('#' + channel(0) + channel(8) + channel(4)).toUpperCase();
}
export function harmonyHues(hue: number, mode: Harmony): number[] {
    return harmonies[mode].map(offset => ((hue + offset) % 360 + 360) % 360);
}
export function semanticPalette(hue: number, saturation: number, lightness: number, mode: Harmony) {
    const hues = harmonyHues(hue, mode);
    const second = hues[1] ?? hue, third = hues[2] ?? second, fourth = hues[3] ?? third;
    const s = Math.max(0, Math.min(100, saturation));
    // Semantic lightness ranges protect text contrast, including high-luminance yellow.
    const tone = Math.max(0, Math.min(100, lightness)) / 100;
    return {
        primary_color: hslHex(hue, s, 10 + tone * 8),
        secondary_color: hslHex(second, s, 16 + tone * 9),
        accent_color: hslHex(third, s * .65, 91 + tone * 4),
        muted_accent_color: hslHex(fourth, s * .35, 92 + tone * 4),
        background_color: hslHex(hue, s * .12, 96 + tone * 2),
        surface_color: hslHex(hue, s * .08, 99),
        text_color: hslHex(hue, s * .18, 10 + tone * 4),
    };
}
