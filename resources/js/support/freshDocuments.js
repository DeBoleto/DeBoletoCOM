const DOCUMENT_PATHS = [
    /\.pdf$/,
    /\/(digital|zip)$/,
    /^\/boxoffice\/ventas\/\d+\/(corte-caja|por-fecha)(\/|$)/,
    /^\/boxoffice\/reportes-por-dia\/pdf$/,
    /\/reportes\/[a-z-]+\/\d+$/,
    /^\/dashboard\/eventos\/\d+\/compradores$/,
    /^\/dashboard\/eventos\/\d+\/reembolsos\/\d+\/[^/]+$/,
    /^\/dashboard\/administradores\/\d+\/documentos\/\d+$/,
    /^\/reembolsos\/comprobante$/,
];

export function isDocumentUrl(url) {
    try {
        const parsed = new URL(url, window.location.origin);

        return parsed.origin === window.location.origin && DOCUMENT_PATHS.some((path) => path.test(parsed.pathname));
    } catch {
        return false;
    }
}

export function freshUrl(url) {
    const parsed = new URL(url, window.location.origin);
    parsed.searchParams.set("t", Date.now().toString());

    return parsed.toString();
}

export function watchDocumentLinks() {
    document.addEventListener(
        "click",
        (event) => {
            const link = event.target instanceof Element ? event.target.closest("a[href]") : null;

            if (link && isDocumentUrl(link.href)) {
                link.href = freshUrl(link.href);
            }
        },
        true,
    );
}
