import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'
import App from './App.jsx'
import { AtlasPreview } from './AtlasPreview.jsx'
import './Themes.css'
import './Glass.css'

createRoot(document.getElementById('root')).render(
  <StrictMode>
    {import.meta.env.VITE_ATLAS_PREVIEW === '1' ? <AtlasPreview /> : <App />}
  </StrictMode>,
)
