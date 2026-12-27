import { createContext, useContext } from 'react';
import { ShopInfo } from '../types/distributor';
import { formatCurrency } from '../utils/wholesale';

export const ShopContext = createContext<ShopInfo | null>(null);

export function useShop(): ShopInfo | null {
  return useContext(ShopContext);
}

/** "Free delivery within 25 km of Parramatta", from the company's delivery settings. */
export function deliveryLine(shop: ShopInfo | null): string {
  if (!shop) return 'Delivery or warehouse pick-up';
  if (shop.deliveryFee <= 0) return 'Free delivery to your store';
  if (shop.freeDelivery) return shop.freeDelivery;
  return `Delivery ${formatCurrency(shop.deliveryFee)} · or pick up free`;
}
