// What differs between the retail shops this app serves: words, pictures, category icons and order.
// The page says which shop it is (data-shop on #root, from RetailStoreController).
import { Archive, Armchair, Baby, BedDouble, Cookie, CookingPot, CupSoda, Droplets, Flower2, LampDesk, LampFloor, Lightbulb, Package, ShoppingBasket, Sofa, Soup, Sparkles, SprayCan, Tv, Wheat } from 'lucide-react';
import bannerLiving from '../assets/images/banner-living.jpg';
import bannerRoom from '../assets/images/banner-room.jpg';
import armchair from '../assets/images/stand-in-armchair.jpg';
import bed from '../assets/images/stand-in-bed.jpg';
import chair from '../assets/images/stand-in-chair.jpg';
import lamp from '../assets/images/stand-in-lamp.jpg';
import lounge from '../assets/images/stand-in-lounge.jpg';
import sofa from '../assets/images/stand-in-sofa.jpg';
import storage from '../assets/images/stand-in-storage.jpg';
import table from '../assets/images/stand-in-table.jpg';
import shopBulk from '../assets/images/grocery/project-bulk.webp';
import heroAisle from '../assets/images/grocery/hero-aisle.webp';
import heroHousehold from '../assets/images/grocery/hero-household.webp';
import shopHome from '../assets/images/grocery/banner-home.webp';
import shopPantry from '../assets/images/grocery/banner-pantry.webp';
import shelfBatteries from '../assets/images/grocery/shelf/home-batteries.webp';
import shelfKecap from '../assets/images/grocery/shelf/sauce-kecap-manis.webp';
import shelfLaundry from '../assets/images/grocery/shelf/clean-laundry-liquid.webp';
import shelfPegs from '../assets/images/grocery/shelf/clean-pegs.webp';
import shelfRice from '../assets/images/grocery/shelf/staple-jasmine-rice.webp';
import shelfSardines from '../assets/images/grocery/shelf/staple-sardines.webp';
import shelfShampoo from '../assets/images/grocery/shelf/care-shampoo.webp';
import shelfChips from '../assets/images/grocery/shelf/snack-chips.webp';
import shelfTea from '../assets/images/grocery/shelf/drink-tea-bags.webp';
import projectRoom from '../assets/images/project-room.webp';

function TableIcon(props) {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={props.strokeWidth ?? 2} strokeLinecap="round" strokeLinejoin="round" {...props}>
      <path d="M3 8h18" />
      <path d="M4.5 8 3.5 19" />
      <path d="M19.5 8l1 11" />
      <path d="M7 8v5h10V8" />
    </svg>
  );
}

const SHOPS = {
  furniture: {
    name: 'ANA Furniture',
    tagline: 'Furniture for every room',
    greeting: 'Find the best furniture for your space',
    search: 'Search furniture',
    searchHint: 'Search sofas, oak, beds…',
    all: 'All furniture',
    browse: 'Browse furniture',
    footer: 'Furniture for living rooms, bedrooms, dining and work, sold in our store and here in our online shop.',
    register: 'Join us and find the best furniture for your space.',
    aboutTitle: 'Furniture for the way you live',
    aboutText: (name) => `${name} sells furniture for living rooms, bedrooms, dining and work — in our store and here in our online shop. Come in to see pieces in person, or order online for delivery or pick-up.`,
    item: ['piece', 'pieces'],
    contactText: 'Questions about a piece, delivery or an order? Send us a message or get in touch directly.',
    contactHint: 'Tell us which piece you’re looking at, or ask about delivery…',
    findText: 'Ready to find your piece?',
    rangeTitle: 'Pieces for every room',
    rangeText: 'Sofas, chairs, tables, beds and storage.',
    storeText: 'Visit us to see and try pieces before you buy, and talk to our team.',
    reviewText: 'Tell other shoppers how your furniture looks at home and how delivery went. Our team checks each review before it goes up.',
    articlesText: 'Buying guides, care tips and room ideas from our team.',
    emptyRange: 'New pieces are on their way',
    emptyWishlist: 'No saved pieces yet',
    hero: { eyebrow: 'New Collection', title: ['Make Your', 'Home Beautiful'] },
    banners: { main: bannerLiving, second: bannerRoom },
    project: {
      eyebrow: 'For homes, offices and rentals',
      title: ['Furnishing a project?', 'Let’s plan it together.'],
      points: ['One quote for everything on your list', 'See and try pieces in our store first', 'Delivery to your door, or pick up from us'],
      cta: 'Talk to our team',
      image: projectRoom,
      contactText: 'Tell us about the space and what you need. We’ll get back to you with a quote.',
      message: 'I’d like a quote for a project.\n\nRooms and pieces I need: ',
    },
    storageKey: 'anafurniture',
    order: [/sofa|couch|sectional/, /chair|stool|seat|bench/, /table|desk|dining/, /bed|mattress/, /storage|cabinet|shel|drawer|wardrobe/],
    icons: [
      [/sofa|couch|lounge|sectional/, Sofa],
      [/arm ?chair|chair|stool|seat|bench/, Armchair],
      [/bed|mattress|bedroom/, BedDouble],
      [/table|dining/, TableIcon],
      [/desk|office|study/, LampDesk],
      [/lamp|light/, LampFloor],
      [/cabinet|storage|drawer|wardrobe|shel|book|chest|sideboard/, Archive],
      [/tv|entertainment|media/, Tv],
      [/kid|baby|nursery/, Baby],
      [/plant|outdoor|garden|patio/, Flower2],
      [/decor|accessor|mirror|rug|cushion/, Sparkles],
    ],
    icon: Armchair,
    standIns: [
      [/sofa|couch|sectional/, sofa],
      [/arm ?chair|recliner/, armchair],
      [/lounge|accent/, lounge],
      [/chair|stool|seat|bench/, chair],
      [/table|desk|console/, table],
      [/bed|mattress|bedroom/, bed],
      [/storage|cabinet|shel|drawer|sideboard|bookcase|wardrobe/, storage],
      [/lamp|light|pendant/, lamp],
    ],
    standIn: lounge,
  },
  grocery: {
    name: 'ANA Shop',
    tagline: 'Everyday essentials for every home',
    greeting: 'Everyday essentials for your home',
    search: 'Search products',
    searchHint: 'Search rice, noodles, soap…',
    all: 'All products',
    browse: 'Browse products',
    footer: 'Rice, noodles, sauces, snacks, drinks, toiletries and household supplies, in our shop and here online.',
    register: 'Join us and get your everyday essentials delivered.',
    aboutTitle: 'Your corner shop, online',
    aboutText: (name) => `${name} sells the things a home runs on: rice, noodles, sauces, snacks, drinks, toiletries and household supplies, in our shop and here online. Order for delivery, or pick up from the shop.`,
    item: ['item', 'items'],
    contactText: 'Questions about a product, delivery or an order? Send us a message or get in touch directly.',
    contactHint: 'Ask about a product, an order or delivery…',
    findText: 'Ready to fill your basket?',
    rangeTitle: 'Everything for the home',
    rangeText: 'Pantry staples, snacks, drinks, toiletries and cleaning supplies.',
    storeText: 'Visit our shop to pick up what you need, and talk to our team.',
    reviewText: 'Tell other shoppers about our products and how delivery went. Our team checks each review before it goes up.',
    articlesText: 'Storage tips, quick recipes and home care guides from our team.',
    emptyRange: 'Our shelves are being stocked',
    emptyWishlist: 'Nothing saved yet',
    hero: { eyebrow: 'Everyday Essentials', title: ['All You Need', 'at Home'] },
    banners: { main: heroAisle, second: heroHousehold },
    // Bright photo: the hero uses dark text on it, without the dark overlay.
    lightBanner: heroHousehold,
    project: {
      eyebrow: 'For offices, cafés and events',
      title: ['Stocking up in bulk?', 'We’ll sort the list.'],
      points: ['One quote for everything on your list', 'Pantry, drinks and cleaning in one order', 'Delivery to your door, or pick up from us'],
      cta: 'Ask about bulk orders',
      image: shopBulk,
      contactText: 'Tell us what you need, how much and by when. We’ll get back to you with a quote.',
      message: 'I’d like a quote for a bulk order.\n\nItems and quantities: ',
    },
    // Its own sign-in page: a wall of shop goods instead of the big photo.
    auth: {
      shelf: [
        [shelfSardines, shelfPegs, shelfChips],
        [shelfKecap, shelfLaundry, shelfTea],
        [shelfBatteries, shelfRice, shelfShampoo],
      ],
      login: { title: 'Good to see you again', subtitle: 'Sign in to see your orders, saved items and delivery addresses.', panel: ['Rice, soap, batteries.', 'One basket.'], submit: 'Sign in' },
      register: { title: 'Open your account', subtitle: 'Save your address once, then restock the cupboard in a few taps.', panel: ['Your corner shop,', 'delivered.'], submit: 'Create account' },
      forgot: { title: 'Forgot your password?', subtitle: 'Enter your email and we’ll send you a link to choose a new one.', panel: ['We’ll get you back', 'to your basket.'] },
      reset: { title: 'Choose a new password', subtitle: 'Use at least 10 characters with letters and numbers.', panel: ['We’ll get you back', 'to your basket.'] },
    },
    storageKey: 'anashop',
    order: [/rice|staple/, /noodle|pasta/, /sauce|spice/, /can|tin/, /snack|biscuit/, /drink|coffee|tea/, /personal|care/, /laundry|clean/, /household|home/],
    icons: [
      [/rice|staple|grain/, Wheat],
      [/noodle|pasta/, Soup],
      [/sauce|spice|oil/, CookingPot],
      [/canned|tinned/, Package],
      [/snack|biscuit/, Cookie],
      [/drink|coffee|tea|beverage/, CupSoda],
      [/personal|beauty|health/, Droplets],
      [/laundry|clean/, SprayCan],
      [/household|home/, Lightbulb],
      [/baby/, Baby],
    ],
    icon: ShoppingBasket,
    standIns: [
      [/soap|tooth|shampoo|hair|cream|personal|care|laundry|clean|household|home|toilet|tissue/, shopHome],
    ],
    standIn: shopPantry,
  },
};

const root = typeof document !== 'undefined' ? document.getElementById('root') : null;

export const SHOP_KEY = SHOPS[root?.dataset.shop] ? root.dataset.shop : 'furniture';
export const brand = SHOPS[SHOP_KEY];
