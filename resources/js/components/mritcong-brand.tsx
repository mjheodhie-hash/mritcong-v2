/** The public default mark. B1.7 will supply published appearance overrides. */
export default function MritcongBrand({ inverse = false }: { inverse?: boolean }) {
    return (
        <span className={`mrit-brand${inverse ? ' mrit-brand--inverse' : ''}`}>
            <span className="mrit-brand__mark">
                <img src="/brand/mritc-logo.webp" alt="" width={1254} height={1254} />
            </span>
            <span className="mrit-brand__text">
                <span className="mrit-brand__name">MRITCONG</span>
                <span className="mrit-brand__sub">MIMAROPA Regional IT Congress</span>
            </span>
        </span>
    );
}
