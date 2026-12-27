import {createRoot} from 'react-dom/client';
import App from './App.tsx';
import { rememberReferral } from '../shared/Referral';
import './index.css';

rememberReferral();
createRoot(document.getElementById('root')!).render(<App />);
