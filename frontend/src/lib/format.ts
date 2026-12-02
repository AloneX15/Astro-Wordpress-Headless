const pen = new Intl.NumberFormat('es-PE', { style: 'currency', currency: 'PEN', minimumFractionDigits: 2 });

/** 22.9 → "S/ 22.90" */
export function formatPEN(value: number): string {
  return pen.format(value);
}
