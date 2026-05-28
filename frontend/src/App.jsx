import { BrowserRouter, Routes, Route, NavLink } from 'react-router-dom';
import Dashboard from './pages/Dashboard';
import OnuList from './pages/OnuList';
import OnuDetail from './pages/OnuDetail';

function App() {
  return (
    <BrowserRouter>
      <div className="min-h-screen bg-gray-950 text-gray-100">
        {/* Top Nav */}
        <nav className="bg-gray-900 border-b border-gray-800 sticky top-0 z-50">
          <div className="max-w-7xl mx-auto px-4 flex items-center h-14 gap-6">
            <NavLink to="/" className="text-lg font-bold text-emerald-400 tracking-tight">
              ⚡ SmartOLT
            </NavLink>
            <NavLink to="/" end className={({ isActive }) =>
              `text-sm font-medium px-3 py-1.5 rounded transition ${isActive ? 'bg-emerald-500/20 text-emerald-400' : 'text-gray-400 hover:text-gray-200'}`
            }>Dashboard</NavLink>
            <NavLink to="/onus" className={({ isActive }) =>
              `text-sm font-medium px-3 py-1.5 rounded transition ${isActive ? 'bg-emerald-500/20 text-emerald-400' : 'text-gray-400 hover:text-gray-200'}`
            }>ONUs</NavLink>
          </div>
        </nav>

        {/* Main Content */}
        <main className="max-w-7xl mx-auto px-4 py-6">
          <Routes>
            <Route path="/" element={<Dashboard />} />
            <Route path="/onus" element={<OnuList />} />
            <Route path="/onus/:id" element={<OnuDetail />} />
          </Routes>
        </main>
      </div>
    </BrowserRouter>
  );
}

export default App;
