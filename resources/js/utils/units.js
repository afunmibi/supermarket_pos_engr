/**
 * Drink-friendly units of measure.
 *
 * A beverage can be sold as a single bottle/can, or as a group - a pack, a
 * carton, a crate. The number stored on the product (its stock and its price)
 * is always "per unit", so a carton priced at 4,800 means the carton, not the
 * bottle. The bulk flag marks the group units: those are the ones where a
 * wrong choice quietly loses money, so the UI prompts to confirm them.
 */
export const UNIT_OPTIONS = [
  { value: 'pcs', label: 'Piece / Bottle / Can (each)', short: 'piece', bulk: false },
  { value: 'pack', label: 'Pack (a few bottles together)', short: 'pack', bulk: true },
  { value: 'carton', label: 'Carton', short: 'carton', bulk: true },
  { value: 'case', label: 'Case', short: 'case', bulk: true },
  { value: 'crate', label: 'Crate', short: 'crate', bulk: true },
  { value: 'dozen', label: 'Dozen', short: 'dozen', bulk: true },
  { value: 'tray', label: 'Tray', short: 'tray', bulk: true },
  { value: 'box', label: 'Box', short: 'box', bulk: true },
  { value: 'keg', label: 'Keg', short: 'keg', bulk: true },
  { value: 'set', label: 'Gift set', short: 'set', bulk: false },
  { value: 'bag', label: 'Bag', short: 'bag', bulk: false },
  { value: 'refill', label: 'Refill', short: 'refill', bulk: false },
];

const byValue = (value) => UNIT_OPTIONS.find((u) => u.value === value);

/** Full label for the product form select. */
export const unitLabel = (value) => byValue(value)?.label ?? value ?? 'Piece';

/** A short word for the till line, e.g. "carton". */
export const unitShort = (value) => byValue(value)?.short ?? value ?? 'piece';

/** Whether the unit is a group of pieces (the risky ones that need confirming). */
export const isBulkUnit = (value) => byValue(value)?.bulk ?? false;

/**
 * A product that carries explicit prices for a full carton and/or pack sizes
 * (3-piece, 6-piece). Its stock is counted in pieces, and any unit with a
 * price > 0 can be sold on the till (including by branch cashiers).
 */
export const isCartonProduct = (product) => (
  Number(product?.pieces_per_carton) >= 1
  && (
    Number(product?.carton_price) > 0
    || Number(product?.three_piece_price) > 0
    || Number(product?.six_piece_price) > 0
  )
);

/** How many pieces one selling unit contains. */
export const piecesInSellUnit = (product, sellUnit) => {
  if (sellUnit === 'carton') return Number(product?.pieces_per_carton) || 1;
  if (sellUnit === 'six_piece') return 6;
  if (sellUnit === 'three_piece') return 3;
  return 1;
};

/** A short unit name for a cart, receipt or sale line. */
export const sellUnitLabel = (sellUnit, quantity = 1) => {
  if (sellUnit === 'carton') return quantity === 1 ? 'carton' : 'cartons';
  if (sellUnit === 'six_piece') return '6-piece pack';
  if (sellUnit === 'three_piece') return '3-piece pack';
  return quantity === 1 ? 'piece' : 'pieces';
};

/**
 * "1 carton (12 pcs)", "2 × 6 pcs (12 pcs)", "2 × 3 pcs (6 pcs)" or "3 pcs" —
 * the phrase used on the till, the receipt and the sale detail page.
 */
export const sellUnitDescription = (item) => {
  const quantity = Number(item?.quantity) || 1;
  const piecesPerUnit = Number(item?.pieces_per_unit)
    || piecesInSellUnit(item, item?.sell_unit);
  const pieces = quantity * piecesPerUnit;

  if (item?.sell_unit === 'carton') {
    return `${quantity} carton${quantity > 1 ? 's' : ''}${piecesPerUnit > 1 ? ` (${pieces} pcs)` : ''}`;
  }

  if (item?.sell_unit === 'six_piece') {
    return `${quantity} × 6 pcs (${pieces} pcs)`;
  }

  if (item?.sell_unit === 'three_piece') {
    return `${quantity} × 3 pcs (${pieces} pcs)`;
  }

  return `${quantity} pc${quantity > 1 ? 's' : ''}`;
};
