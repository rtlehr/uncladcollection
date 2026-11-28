/** Allocate integer percentages, retaining relative weights and a minimum of 1%. */
export function normalizeColumnWidths(weights: number[]): number[] {
    if (!weights.length) return [];
    const safe = weights.map(w => Number.isFinite(w) && w > 0 ? w : 1);
    const total = safe.reduce((a,b) => a+b,0);
    const exact = safe.map(w => w / total * 100);
    const result = exact.map(w => Math.max(1, Math.floor(w)));
    let remaining = 100 - result.reduce((a,b) => a+b,0);
    while (remaining > 0) {
        const index = result.reduce((best,w,i) => exact[i]-w > exact[best]-result[best] ? i : best,0);
        result[index]++; remaining--;
    }
    while (remaining < 0) {
        const candidates = result.map((w,i)=>({w,i})).filter(x=>x.w>1);
        const index = candidates.reduce((best,x)=> x.w-exact[x.i] > best.w-exact[best.i] ? x : best).i;
        result[index]--; remaining++;
    }
    return result;
}
