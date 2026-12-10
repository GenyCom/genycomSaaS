/**
 * Safely parse a TVA rate without treating 0 as falsy.
 */
export function parseTvaRate(value, fallback = 0) {
  if (value === null || value === undefined || value === '') return fallback
  const num = Number(typeof value === 'string' ? value.replace(',', '.').trim() : value)
  return Number.isFinite(num) ? num : fallback
}

/**
 * Resolve the tenant's configured default TVA rate (is_default -> first configured -> 0).
 */
export function getDefaultTvaRate(tauxTvaList = []) {
  if (!Array.isArray(tauxTvaList) || tauxTvaList.length === 0) return 0
  const def = tauxTvaList.find(t => Boolean(t.is_default)) || tauxTvaList[0]
  return parseTvaRate(def?.taux, 0)
}

/**
 * Check whether a numeric rate exists in the configured TVA options.
 */
export function hasTvaOption(tauxTvaList = [], rate) {
  const num = parseTvaRate(rate, NaN)
  if (Number.isNaN(num) || !Array.isArray(tauxTvaList)) return false
  return tauxTvaList.some(t => Math.abs(parseTvaRate(t.taux, NaN) - num) < 0.001)
}

/**
 * Resolve the effective TVA rate for a product when adding it to a document.
 * Falls back to the tenant default if the product has no rate or uses a rate
 * that is not configured in tauxTvaList (e.g. legacy 20% when only 0% exists).
 */
export function resolveProductTvaRate(productOrRate, tauxTvaList = []) {
  const defaultRate = getDefaultTvaRate(tauxTvaList)
  const raw = (productOrRate && typeof productOrRate === 'object')
    ? (productOrRate.taux_tva !== undefined ? productOrRate.taux_tva : productOrRate.tva)
    : productOrRate
  const parsed = parseTvaRate(raw, NaN)
  if (Number.isNaN(parsed)) return defaultRate
  if (Array.isArray(tauxTvaList) && tauxTvaList.length > 0 && !hasTvaOption(tauxTvaList, parsed)) {
    return defaultRate
  }
  return parsed
}

/**
 * Build <select> options from tauxTvaList and preserve currentRate if absent
 * (e.g. historical documents) so the dropdown never renders blank.
 */
export function getSelectableTvaOptions(tauxTvaList = [], currentRate = null, asString = false) {
  const options = Array.isArray(tauxTvaList)
    ? tauxTvaList.map(t => {
        const num = parseTvaRate(t.taux, 0)
        return {
          key: t.id ?? `tva-${num}`,
          value: asString ? String(num) : num,
          label: `${num}%`,
        }
      })
    : []

  const cur = parseTvaRate(currentRate, NaN)
  if (!Number.isNaN(cur) && !hasTvaOption(tauxTvaList, cur)) {
    options.push({
      key: `fallback-${cur}`,
      value: asString ? String(cur) : cur,
      label: `${cur}%`,
    })
  }
  return options
}
