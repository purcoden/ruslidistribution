import { OptionPicker as Picker } from '../../shared/OptionPicker';
import { colourOf, isColourOption } from '../lib/catalog';

const swatch = (name, value) => (isColourOption(name) ? colourOf(value) : null);

export function OptionPicker({ product, variant, onChange }) {
  return <Picker variants={product.variants} variant={variant} onChange={onChange} swatch={swatch} />;
}
