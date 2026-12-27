import type { Product } from '../types/distributor';

/**
 * The API lists every flavour or size as its own item, which is what the cart and the POS work with.
 * Lists show one card per product: its cheapest variant that is in stock, standing in for all of them.
 */
export function groupVariants(products: Product[]): Product[] {
  const groups = new Map<string, Product[]>();
  for (const product of products) {
    const group = groups.get(product.productId);
    if (group) group.push(product);
    else groups.set(product.productId, [product]);
  }

  return [...groups.values()].map((variants) => {
    if (variants.length === 1) return variants[0];
    const inStock = variants.filter((v) => v.stockPacks > 0);
    const shown = (inStock.length ? inStock : variants).reduce((a, b) => (b.pricePerCarton < a.pricePerCarton ? b : a));

    return {
      ...shown,
      name: shown.productName,
      image: shown.cover ?? shown.image,
      netWeight: `${variants.length} options`,
      stockCartons: variants.reduce((sum, v) => sum + v.stockCartons, 0),
      stockPacks: variants.reduce((sum, v) => sum + v.stockPacks, 0),
      variants,
      priceFrom: variants.some((v) => v.pricePerCarton !== shown.pricePerCarton),
    };
  });
}

/** What the option buttons need to know of each variant. */
export const asOptions = (variants: Product[]) => variants.map((v) => ({ id: v.id, options: v.options, stock: v.stockPacks }));
