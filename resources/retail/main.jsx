import { createRoot } from 'react-dom/client';
import App from './App';
import { rememberReferral } from '../shared/Referral';
import './styles.css';

rememberReferral();
createRoot(document.getElementById('root')).render(<App />);
