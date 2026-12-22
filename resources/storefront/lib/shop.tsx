import { createContext, useContext } from 'react';
import { ShopInfo } from '../types/distributor';
import { formatCurrency } from '../utils/wholesale';

export const ShopContext = createContext<ShopInfo | null>(null);

export function useShop(): ShopInfo | null {
  return useContext(ShopContext);
}

/** "Free delivery on orders over A$300.00", from the company's delivery settings. */
export function deliveryLine(shop: ShopInfo | null): string {
  if (!shop) return 'Delivery or warehouse pick-up';
  if (shop.deliveryFee <= 0) return 'Free delivery to your store';
  if (shop.freeDeliveryOver) return `Free delivery on orders over ${formatCurrency(shop.freeDeliveryOver)}`;
  return `Delivery ${formatCurrency(shop.deliveryFee)} · or pick up free`;
}
