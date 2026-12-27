import React from 'react';
import { PageHero } from '../../shared/PageHero';
import { useShop } from '../lib/shop';

interface PageHeaderProps extends Omit<React.ComponentProps<typeof PageHero>, 'images'> {
  /** Which page's pictures to show, as named in the admin panel (Settings, Web content). */
  page: string;
}

export const PageHeader: React.FC<PageHeaderProps> = ({ page, width = 'max-w-[1380px] px-4 sm:px-6', ...hero }) => (
  <PageHero images={useShop()?.pageImages?.[page] ?? []} width={width} {...hero} />
);
