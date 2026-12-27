import { brand } from './brand';

// The API lists every colour/size of a product as its own item; the shop shows one product with options.

const COLOURS = {
  black: '#1F1B18', charcoal: '#36383A', graphite: '#3F4144', grey: '#8C8A86', gray: '#8C8A86', silver: '#C9CACB', white: '#FAFAF7',
  ivory: '#F4EEDF', cream: '#EFE4CF', beige: '#D4BC9C', sand: '#D8C3A0', taupe: '#A39283', linen: '#E3D9C6', stone: '#B9B1A4',
  brown: '#7A4A26', chocolate: '#4A3022', walnut: '#5C3D2A', oak: '#B98A57', natural: '#C9A27A', teak: '#9C6B3E', mahogany: '#6A2E22',
  tan: '#C08A5A', caramel: '#B5712F', cognac: '#9A4F1E', rust: '#A4492A', terracotta: '#C2603F', orange: '#E07A2E', mustard: '#C99A2E',
  yellow: '#E5C04A', olive: '#6E7340', sage: '#9CAB8C', green: '#4F6B45', forest: '#2F4A33', emerald: '#2F6B52', teal: '#2E6E6E',
  blue: '#3E5F8A', navy: '#25334F', 'sky blue': '#8FB3D1', pink: '#D9A3A6', blush: '#E2B8B2', red: '#A33A32', burgundy: '#6B2430', purple: '#5E4A7A',
};

const COLOUR_KEYS = ['colour', 'color', 'finish', 'fabric colour', 'fabric color'];

export function colourOf(value = '') {
  const name = value.toLowerCase().trim();
  if (COLOURS[name]) return COLOURS[name];
  const word = Object.keys(COLOURS).find((key) => name.includes(key));
  return word ? COLOURS[word] : null;
}

export function isColourOption(name = '') {
  return COLOUR_KEYS.includes(name.toLowerCase());
}

export function optionText(options = {}) {
  return Object.values(options).join(' · ');
}

export function groupProducts(items) {
  const byProduct = new Map();
  for (const item of items) {
    const key = String(item.productId ?? item.id);
    let product = byProduct.get(key);
    if (!product) {
      product = {
        id: key,
        name: item.productName ?? item.name,
        category: item.category,
        brand: item.brand,
        description: item.description,
        // The main photo, for cards. On the product page each option has its own set.
        images: [item.cover ?? item.image].filter(Boolean),
        featured: Boolean(item.bestSeller),
        addedAt: item.addedAt ?? null,
        origin: item.origin ?? null,
        rating: item.rating ?? null,
        deals: item.deals ?? [],
        refundable: Boolean(item.refundable),
        ingredients: item.ingredients ?? null,
        allergens: item.allergenNote ?? null,
        variants: [],
      };
      byProduct.set(key, product);
    }
    product.variants.push({
      id: String(item.id),
      sku: item.sku,
      options: item.options && !Array.isArray(item.options) ? item.options : {},
      images: item.images?.length ? item.images : item.image ? [item.image] : [],
      price: Number(item.pricePerPack) || 0,
      listPrice: Number(item.listPricePerPack) || 0,
      stock: Number(item.stockPacks) || 0,
      dimensions: item.dimensions ?? {},
      weightKg: item.weightKg ?? null,
      sale: item.sale ?? null,
      size: item.size ?? null,
      unitPrice: item.unitPrice ?? null,
    });
  }

  return [...byProduct.values()].map((product) => {
    const prices = product.variants.map((v) => v.price);
    const cheapest = product.variants.reduce((a, b) => (b.price < a.price ? b : a));
    const colours = [];
    for (const variant of product.variants) {
      for (const [name, value] of Object.entries(variant.options)) {
        if (isColourOption(name) && !colours.some((c) => c.value === value)) colours.push({ value, hex: colourOf(value) });
      }
    }
    return {
      ...product,
      price: Math.min(...prices),
      maxPrice: Math.max(...prices),
      listPrice: cheapest.listPrice,
      onSale: cheapest.listPrice > cheapest.price + 0.004,
      // Percentage and last day of a product sale, for the badge and the promo page.
      sale: product.variants.find((v) => v.sale)?.sale ?? null,
      saving: Math.max(0, cheapest.listPrice - cheapest.price),
      inStock: product.variants.some((v) => v.stock > 0),
      // Size and "$x per kg" of the cheapest option, for grocery cards (only one option, or the "From" price).
      size: product.variants.length === 1 ? cheapest.size : null,
      unitPrice: cheapest.unitPrice,
      colours,
    };
  });
}

/** The option shown first: the first one we can sell. */
export function firstVariant(product) {
  return product.variants.find((v) => v.stock > 0) ?? product.variants[0];
}

/** variantId → { product, variant } */
export function indexVariants(products) {
  const index = new Map();
  for (const product of products) {
    for (const variant of product.variants) index.set(variant.id, { product, variant });
  }
  return index;
}

export const SORTS = [
  { id: 'featured', label: 'Featured' },
  { id: 'newest', label: 'Newest' },
  { id: 'price-asc', label: 'Price: low to high' },
  { id: 'price-desc', label: 'Price: high to low' },
  { id: 'name', label: 'Name A–Z' },
];

export function sortProducts(list, sort) {
  const items = [...list];
  switch (sort) {
    case 'newest':
      return items.sort((a, b) => (b.addedAt ?? '').localeCompare(a.addedAt ?? ''));
    case 'price-asc':
      return items.sort((a, b) => a.price - b.price);
    case 'price-desc':
      return items.sort((a, b) => b.price - a.price);
    case 'name':
      return items.sort((a, b) => a.name.localeCompare(b.name));
    default:
      return items.sort((a, b) => Number(b.featured) - Number(a.featured) || Number(b.inStock) - Number(a.inStock) || a.name.localeCompare(b.name));
  }
}

export function searchProducts(list, query) {
  const words = query.toLowerCase().split(/\s+/).filter(Boolean);
  if (!words.length) return list;
  return list.filter((p) => {
    const text = [p.name, p.category, p.brand, p.description, ...p.variants.flatMap((v) => [v.sku, ...Object.values(v.options)])].join(' ').toLowerCase();
    return words.every((word) => text.includes(word));
  });
}

// Categories in the order people shop them (per shop, see brand.jsx), then the rest A–Z.
const ROOM_ORDER = brand.order;

export function sortCategories(names) {
  const rank = (name) => {
    const i = ROOM_ORDER.findIndex((pattern) => pattern.test(name.toLowerCase()));
    return i === -1 ? ROOM_ORDER.length : i;
  };
  return [...names].sort((a, b) => rank(a) - rank(b) || a.localeCompare(b));
}
