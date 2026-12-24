// What differs between the retail shops this app serves: words, pictures, category icons and order.
// The page says which shop it is (data-shop on #root, from RetailStoreController).
import { Apple, Archive, Armchair, Baby, BedDouble, Beef, Carrot, Croissant, CupSoda, Flower2, LampDesk, LampFloor, Milk, ShoppingBasket, Snowflake, Sofa, Sparkles, SprayCan, Tv, Wheat } from 'lucide-react';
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
import groceryBakery from '../assets/images/grocery/banner-bakery.jpg';
import groceryBreakfast from '../assets/images/grocery/banner-breakfast.jpg';
import groceryFresh from '../assets/images/grocery/banner-fresh.jpg';
import groceryJuice from '../assets/images/grocery/banner-juice.jpg';
import groceryMarket from '../assets/images/grocery/banner-market.jpg';
import groceryProject from '../assets/images/grocery/project-produce.webp';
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
    tagline: 'Groceries and everyday essentials',
    greeting: 'Fresh food and everyday essentials',
    search: 'Search groceries',
    searchHint: 'Search apples, milk, bread…',
    all: 'All groceries',
    browse: 'Browse groceries',
    footer: 'Fresh fruit and vegetables, dairy, bakery, pantry staples and household essentials, in our shop and here online.',
    register: 'Join us and get your groceries delivered.',
    aboutTitle: 'Your local grocer, online',
    aboutText: (name) => `${name} sells fresh fruit and vegetables, dairy, bakery, pantry staples and household essentials — in our shop and here online. Order for delivery, or pick up from the shop.`,
    item: ['item', 'items'],
    contactText: 'Questions about a product, delivery or an order? Send us a message or get in touch directly.',
    contactHint: 'Ask about a product, an order or delivery…',
    findText: 'Ready to fill your basket?',
    rangeTitle: 'Everything for the week',
    rangeText: 'Fresh produce, dairy, bakery, pantry and household essentials.',
    storeText: 'Visit our shop to choose your own produce, and talk to our team.',
    reviewText: 'Tell other shoppers about our produce and how delivery went. Our team checks each review before it goes up.',
    articlesText: 'Storage tips, quick recipes and pantry guides from our team.',
    emptyRange: 'Our shelves are being stocked',
    emptyWishlist: 'Nothing saved yet',
    hero: { eyebrow: 'Fresh Every Day', title: ['Fresh Food,', 'Delivered'] },
    banners: { main: groceryFresh, second: groceryMarket },
    project: {
      eyebrow: 'For offices, cafés and events',
      title: ['Need groceries in bulk?', 'We’ll sort the list.'],
      points: ['One quote for everything on your list', 'Fresh, pantry and household in one order', 'Delivery to your door, or pick up from us'],
      cta: 'Ask about bulk orders',
      image: groceryProject,
      contactText: 'Tell us what you need, how much and by when. We’ll get back to you with a quote.',
      message: 'I’d like a quote for a bulk order.\n\nItems and quantities: ',
    },
    storageKey: 'anashop',
    order: [/fruit/, /veg/, /dairy|egg/, /bakery|bread/, /meat|seafood|fish/, /pantry/, /snack|drink/, /frozen/, /household|home|clean/],
    icons: [
      [/fruit/, Apple],
      [/veg/, Carrot],
      [/dairy|egg|milk/, Milk],
      [/bakery|bread/, Croissant],
      [/meat|seafood|fish|poultry/, Beef],
      [/pantry|rice|pasta/, Wheat],
      [/snack|drink|beverage/, CupSoda],
      [/frozen/, Snowflake],
      [/household|home|clean|laundry/, SprayCan],
      [/baby/, Baby],
      [/personal|beauty|health/, Sparkles],
    ],
    icon: ShoppingBasket,
    standIns: [
      [/fruit|veg|produce/, groceryMarket],
      [/bakery|bread|cookie/, groceryBakery],
      [/drink|juice|snack/, groceryJuice],
      [/dairy|egg|yoghurt|cheese|breakfast|pantry/, groceryBreakfast],
    ],
    standIn: groceryFresh,
  },
};

const root = typeof document !== 'undefined' ? document.getElementById('root') : null;

export const SHOP_KEY = SHOPS[root?.dataset.shop] ? root.dataset.shop : 'furniture';
export const brand = SHOPS[SHOP_KEY];
