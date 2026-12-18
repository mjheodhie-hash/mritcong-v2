/** The public default mark. B1.7 will supply published appearance overrides. */
export default function MritcongBrand({ inverse = false, logoUrl }: { inverse?: boolean; logoUrl?:string }) {
    return (
        <span className={`mrit-brand${inverse ? ' mrit-brand--inverse' : ''}`}>
            <span className="mrit-brand__mark">
                <img src={logoUrl??"/brand/current/logo"} alt="" width={1254} height={1254} />
            </span>
            <span className="mrit-brand__text">
                <span className="mrit-brand__name">MRITCONG</span>
                <span className="mrit-brand__sub">MIMAROPA Regional IT Congress</span>
            </span>
        </span>
    );
}
