/**
 * Nigerian Naira formatting, used everywhere a fee amount is displayed.
 * Values arrive from the backend as decimal-cast strings (e.g. "45000.00"),
 * so this always coerces through Number first.
 */
export function formatNaira(amount) {
    const n = Number(amount ?? 0)
    return new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', minimumFractionDigits: 2 }).format(n)
}
