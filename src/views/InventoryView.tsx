import React, { useState, useEffect } from 'react';
import { useAuth } from '../context/AuthContext';
import { apiGetTable, apiInsertRecord, apiUpdateRecord } from '../lib/db';
import {
  Package,
  Plus,
  Search,
  Download,
  AlertTriangle,
  ArrowDownLeft,
  ArrowUpRight,
  Boxes,
  CheckCircle2,
  Filter,
  Building2
} from 'lucide-react';

interface InventoryItem {
  id: number;
  item_code: string;
  name: string;
  category: 'Consumable' | 'Equipment' | 'Rehab Supplies' | 'Apparel' | 'Diagnostic';
  department: string;
  current_stock: number;
  min_reorder_level: number;
  unit: string;
  unit_price: number;
  branch_name: string;
  last_updated: string;
}

const DEMO_ITEMS: InventoryItem[] = [
  { id: 1, item_code: 'MED-TAPE-01', name: 'Kinesiology Sports Tape (5cm x 5m)', category: 'Consumable', department: 'Physiotherapy & Rehabilitation', current_stock: 45, min_reorder_level: 15, unit: 'Rolls', unit_price: 350, branch_name: 'Bengaluru - Main High Performance Centre', last_updated: '2026-11-10 10:00' },
  { id: 2, item_code: 'MED-NDL-02', name: 'Dry Needling Sterilized Needles (0.30x50mm)', category: 'Consumable', department: 'Physiotherapy & Rehabilitation', current_stock: 120, min_reorder_level: 30, unit: 'Boxes', unit_price: 600, branch_name: 'Bengaluru - Main High Performance Centre', last_updated: '2026-11-10 11:30' },
  { id: 3, item_code: 'REH-BAND-03', name: 'TheraBand Resistance Exercise Loop Set', category: 'Rehab Supplies', department: 'Physiotherapy & Rehabilitation', current_stock: 25, min_reorder_level: 10, unit: 'Sets', unit_price: 1200, branch_name: 'Bengaluru - Main High Performance Centre', last_updated: '2026-11-09 15:45' },
  { id: 4, item_code: 'SNC-BAR-01', name: 'Olympic Barbell 20kg Hard Chrome', category: 'Equipment', department: 'Strength & Conditioning', current_stock: 8, min_reorder_level: 2, unit: 'Bars', unit_price: 18000, branch_name: 'Bengaluru - Main High Performance Centre', last_updated: '2026-11-08 09:15' },
  { id: 5, item_code: 'NUT-WHEY-01', name: 'Hydrolyzed Whey Isolate 1kg', category: 'Consumable', department: 'Sports Nutrition', current_stock: 18, min_reorder_level: 8, unit: 'Tubs', unit_price: 3800, branch_name: 'Bengaluru - Main High Performance Centre', last_updated: '2026-11-11 14:00' }
];

export const InventoryView: React.FC = () => {
  const { role, activeBranch } = useAuth();
  const [activeTab, setActiveTab] = useState<'catalog' | 'stock_movement' | 'allocations' | 'low_stock'>('catalog');
  const [items, setItems] = useState<InventoryItem[]>(() => {
    try {
      const saved = localStorage.getItem('sixs_inventory_items');
      if (saved) return JSON.parse(saved);
    } catch (e) {
      console.warn('Error reading saved inventory:', e);
    }
    return DEMO_ITEMS;
  });

  // Sync inventory to localStorage
  useEffect(() => {
    try {
      localStorage.setItem('sixs_inventory_items', JSON.stringify(items));
    } catch (e) {
      console.warn('Error saving inventory to localStorage:', e);
    }
  }, [items]);

  // Load items from Supabase inventory_items table on mount
  useEffect(() => {
    let isMounted = true;
    apiGetTable('inventory_items').then((dbItems) => {
      if (dbItems && dbItems.length > 0 && isMounted) {
        const formatted: InventoryItem[] = dbItems.map((r: any) => ({
          id: r.id,
          item_code: r.item_code || `INV-${r.id}`,
          name: r.item_name || r.name,
          category: r.category || 'Consumable',
          department: r.department_name || r.department || 'Physiotherapy & Rehabilitation',
          current_stock: r.quantity !== undefined ? r.quantity : (r.current_stock ?? 10),
          min_reorder_level: r.reorder_level || r.min_reorder_level || 5,
          unit: r.unit || 'Units',
          unit_price: Number(r.unit_price) || 0,
          branch_name: activeBranch?.name || 'Bengaluru - Main High Performance Centre',
          last_updated: r.updated_at ? new Date(r.updated_at).toISOString().replace('T', ' ').substring(0, 16) : new Date().toISOString().substring(0, 16)
        }));
        setItems(formatted);
      }
    }).catch(err => console.warn('Could not fetch inventory from DB:', err));
    return () => { isMounted = false; };
  }, []);

  const [search, setSearch] = useState('');
  const [selectedDept, setSelectedDept] = useState<string>('All');
  const [isAddModalOpen, setIsAddModalOpen] = useState(false);

  // New item form state
  const [newItem, setNewItem] = useState({
    item_code: '',
    name: '',
    category: 'Consumable' as InventoryItem['category'],
    department: 'Physiotherapy',
    current_stock: 10,
    min_reorder_level: 5,
    unit: 'Units',
    unit_price: 500,
  });

  const filteredItems = items.filter((item) => {
    const matchesSearch =
      item.name.toLowerCase().includes(search.toLowerCase()) ||
      item.item_code.toLowerCase().includes(search.toLowerCase());
    const matchesDept = selectedDept === 'All' || item.department === selectedDept;
    const matchesBranch = !activeBranch || activeBranch.id === 0 || item.branch_name === activeBranch.name;
    return matchesSearch && matchesDept && matchesBranch;
  });

  const lowStockItems = items.filter((i) => i.current_stock <= i.min_reorder_level);
  const outOfStockItems = items.filter((i) => i.current_stock === 0);

  const handleAddItem = (e: React.FormEvent) => {
    e.preventDefault();
    const created: InventoryItem = {
      id: Date.now(),
      ...newItem,
      branch_name: activeBranch?.name || 'Bengaluru - Main High Performance Centre',
      last_updated: new Date().toISOString().replace('T', ' ').substring(0, 16),
    };
    setItems([created, ...items]);
    setIsAddModalOpen(false);
    setNewItem({
      item_code: '',
      name: '',
      category: 'Consumable',
      department: 'Physiotherapy',
      current_stock: 10,
      min_reorder_level: 5,
      unit: 'Units',
      unit_price: 500,
    });

    // Persist to Supabase inventory_items table
    apiInsertRecord('inventory_items', {
      item_code: created.item_code,
      item_name: created.name,
      category: created.category,
      department_name: created.department,
      quantity: created.current_stock,
      unit: created.unit,
      reorder_level: created.min_reorder_level,
      unit_price: created.unit_price,
      status: created.current_stock > 0 ? 'In Stock' : 'Out of Stock'
    }).catch(err => console.warn('Supabase inventory_items insert note:', err));
  };

  const handleExportCSV = () => {
    const headers = 'Item Code,Item Name,Category,Department,Stock,Unit,Reorder Level,Unit Price,Branch\n';
    const rows = filteredItems
      .map(
        (i) =>
          `"${i.item_code}","${i.name}","${i.category}","${i.department}",${i.current_stock},"${i.unit}",${i.min_reorder_level},${i.unit_price},"${i.branch_name}"`
      )
      .join('\n');
    const blob = new Blob([headers + rows], { type: 'text/csv' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `inventory_export_${new Date().toISOString().slice(0, 10)}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  };

  return (
    <div className="space-y-6">
      {/* Top Header Card */}
      <div className="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <span className="p-2 bg-blue-50 text-blue-600 rounded-xl">
              <Package className="w-5 h-5" />
            </span>
            <div>
              <h1 className="text-xl font-black text-slate-800 tracking-tight">Clinic & Facility Inventory</h1>
              <p className="text-xs text-slate-500 mt-0.5">
                Manage stock supplies, rehabilitation equipment, consumable levels, and department disbursements
              </p>
            </div>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <button
            onClick={handleExportCSV}
            className="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-50 transition flex items-center gap-2"
          >
            <Download className="w-4 h-4 text-slate-500" />
            Export CSV
          </button>
          <button
            onClick={() => setIsAddModalOpen(true)}
            className="px-4 py-2.5 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 transition flex items-center gap-2 shadow-sm shadow-blue-500/20"
          >
            <Plus className="w-4 h-4" />
            Add New Item
          </button>
        </div>
      </div>

      {/* Metric Counters Banner (Legacy PHP Style) */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider">Total SKUs Tracked</p>
            <p className="text-3xl font-extrabold text-[#0a192f] mt-1">{items.length}</p>
            <p className="text-[10px] text-slate-400 mt-1">Across 5 departments</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-blue-500/20 text-[#005af5] flex items-center justify-center font-bold text-xl select-none">
            📦
          </div>
        </div>

        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider">Out of Stock</p>
            <p className="text-3xl font-extrabold text-red-600 mt-1">{outOfStockItems.length}</p>
            <p className="text-[10px] text-red-500 font-semibold mt-1">Immediate reorder</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-red-500/20 text-red-600 flex items-center justify-center font-bold text-xl select-none">
            ⚠️
          </div>
        </div>

        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider">Low Stock Warnings</p>
            <p className="text-3xl font-extrabold text-amber-600 mt-1">{lowStockItems.length}</p>
            <p className="text-[10px] text-amber-600 font-semibold mt-1">Below minimum level</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-amber-500/20 text-amber-600 flex items-center justify-center font-bold text-xl select-none">
            🔔
          </div>
        </div>

        <div className="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 p-6 rounded-2xl flex items-center justify-between">
          <div>
            <p className="text-slate-500 text-sm font-semibold uppercase tracking-wider">Branch Scope</p>
            <p className="text-lg font-black text-[#0a192f] mt-1 truncate max-w-[140px]" title={activeBranch?.name || 'Main Branch'}>
              {activeBranch?.name ? (activeBranch.name.includes('-') ? activeBranch.name.split('-')[0].trim() : activeBranch.name) : 'Main Branch'}
            </p>
            <p className="text-[10px] text-emerald-600 font-semibold mt-1">Synchronized</p>
          </div>
          <div className="w-12 h-12 rounded-full bg-emerald-500/20 text-emerald-600 flex items-center justify-center font-bold text-xl select-none">
            🏢
          </div>
        </div>
      </div>

      {/* Sub-Tabs Navigation (Legacy PHP Style) */}
      <div>
        <div className="inline-flex bg-white/90 backdrop-blur-2xl border border-white/50 rounded-xl p-1 gap-1 shadow-xs">
          <button
            onClick={() => setActiveTab('catalog')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeTab === 'catalog'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <Boxes className="w-3.5 h-3.5" />
            <span>Items Catalog</span>
          </button>

          <button
            onClick={() => setActiveTab('stock_movement')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeTab === 'stock_movement'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <ArrowDownLeft className="w-3.5 h-3.5" />
            <span>Stock In / Out</span>
          </button>

          <button
            onClick={() => setActiveTab('allocations')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeTab === 'allocations'
                ? 'bg-[#005af5] text-white shadow-sm'
                : 'text-slate-600 hover:text-[#005af5] hover:bg-white/80'
            }`}
          >
            <ArrowUpRight className="w-3.5 h-3.5" />
            <span>Disbursements</span>
          </button>

          <button
            onClick={() => setActiveTab('low_stock')}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider transition flex items-center gap-1.5 ${
              activeTab === 'low_stock'
                ? 'bg-red-600 text-white shadow-sm'
                : 'text-slate-600 hover:text-red-600 hover:bg-white/80'
            }`}
          >
            <AlertTriangle className="w-3.5 h-3.5" />
            <span>Out of Stock ({outOfStockItems.length})</span>
          </button>
        </div>
      </div>

      {/* Tab 1: Catalog */}
      {activeTab === 'catalog' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <div className="flex flex-col sm:flex-row items-center justify-between gap-3">
            <div className="relative w-full sm:w-80">
              <Search className="w-4 h-4 absolute left-3 top-3 text-slate-400" />
              <input
                type="text"
                placeholder="Search item name or code..."
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                className="w-full pl-9 pr-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-blue-500/20"
              />
            </div>

            <div className="flex items-center gap-2 w-full sm:w-auto">
              <Filter className="w-4 h-4 text-slate-400" />
              <select
                value={selectedDept}
                onChange={(e) => setSelectedDept(e.target.value)}
                className="px-3 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 bg-white"
              >
                <option value="All">All Departments</option>
                <option value="Physiotherapy">Physiotherapy</option>
                <option value="Strength & Conditioning">Strength & Conditioning</option>
                <option value="Nutrition">Nutrition</option>
                <option value="Psychology">Psychology</option>
                <option value="Biomechanics">Biomechanics</option>
              </select>
            </div>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs border-collapse">
              <thead>
                <tr className="bg-slate-50/80 text-slate-500 font-bold border-b border-slate-200">
                  <th className="py-3 px-4">Item Code</th>
                  <th className="py-3 px-4">Product Name</th>
                  <th className="py-3 px-4">Category</th>
                  <th className="py-3 px-4">Department</th>
                  <th className="py-3 px-4">Current Stock</th>
                  <th className="py-3 px-4">Reorder Level</th>
                  <th className="py-3 px-4">Unit Price (INR)</th>
                  <th className="py-3 px-4">Branch</th>
                  <th className="py-3 px-4">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {filteredItems.length === 0 ? (
                  <tr>
                    <td colSpan={9} className="py-12 text-center text-slate-400">
                      <Package className="w-8 h-8 text-slate-300 stroke-[1.5] mx-auto mb-2" />
                      <p className="text-sm font-semibold text-slate-600">No inventory items in stock</p>
                      <p className="text-xs text-slate-400 mt-0.5">Click "+ Add Inventory Item" above to register clinical consumables or equipment.</p>
                    </td>
                  </tr>
                ) : (
                  filteredItems.map((item) => {
                    const isOut = item.current_stock === 0;
                    const isLow = !isOut && item.current_stock <= item.min_reorder_level;
                    return (
                      <tr key={item.id} className="hover:bg-slate-50/60 transition">
                        <td className="py-3 px-4 font-mono font-bold text-slate-600">{item.item_code}</td>
                        <td className="py-3 px-4 font-bold text-slate-800">{item.name}</td>
                        <td className="py-3 px-4">
                          <span className="px-2 py-0.5 rounded-full text-3xs font-black uppercase tracking-wider bg-slate-100 text-slate-700">
                            {item.category}
                          </span>
                        </td>
                        <td className="py-3 px-4 text-slate-600 font-semibold">{item.department}</td>
                        <td className="py-3 px-4 font-black text-slate-800">
                          {item.current_stock} {item.unit}
                        </td>
                        <td className="py-3 px-4 text-slate-500">{item.min_reorder_level} {item.unit}</td>
                        <td className="py-3 px-4 font-semibold text-slate-700">₹{item.unit_price.toLocaleString('en-IN')}</td>
                        <td className="py-3 px-4 text-slate-500 truncate max-w-[140px]">{item.branch_name}</td>
                        <td className="py-3 px-4">
                          {isOut ? (
                            <span className="px-2 py-0.5 rounded-full text-3xs font-black uppercase tracking-wider bg-red-100 text-red-600">
                              Out of Stock
                            </span>
                          ) : isLow ? (
                            <span className="px-2 py-0.5 rounded-full text-3xs font-black uppercase tracking-wider bg-amber-100 text-amber-700">
                              Low Stock
                            </span>
                          ) : (
                            <span className="px-2 py-0.5 rounded-full text-3xs font-black uppercase tracking-wider bg-emerald-100 text-emerald-700">
                              In Stock
                            </span>
                          )}
                        </td>
                      </tr>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Tab 2: Stock In / Out Movement */}
      {activeTab === 'stock_movement' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <div className="flex items-center justify-between">
            <h3 className="text-sm font-bold text-slate-800">Recent Inward Goods & Dispatch History</h3>
            <span className="text-2xs text-slate-400">Past 30 Days Audit Log</span>
          </div>
          <div className="space-y-3">
            <div className="p-8 text-center text-slate-400">
              <Boxes className="w-8 h-8 text-slate-300 stroke-[1.5] mx-auto mb-2" />
              <p className="text-xs font-semibold text-slate-600">No inward goods or dispatch history</p>
              <p className="text-3xs text-slate-400 mt-0.5">Inventory stock adjustments and disbursements will be logged here.</p>
            </div>
          </div>
        </div>
      )}

      {/* Tab 3: Department Disbursements */}
      {activeTab === 'allocations' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <h3 className="text-sm font-bold text-slate-800">Specialist Consumables Quota & Equipment Custody</h3>
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {[
              { dept: 'Physiotherapy', head: 'Dr. Arunkumar' },
              { dept: 'Strength & Conditioning', head: 'Coach Vikram' },
              { dept: 'Nutrition', head: 'Dr. Sneha' },
              { dept: 'Psychology', head: 'Dr. Priya' },
              { dept: 'Biomechanics', head: 'Dr. Rajesh' },
            ].map((d, i) => {
              const deptItems = items.filter(it => it.department.toLowerCase().includes(d.dept.toLowerCase()));
              const totalVal = deptItems.reduce((acc, it) => acc + (it.current_stock * it.unit_price), 0);
              return (
                <div key={i} className="p-4 rounded-xl border border-slate-200/70 bg-slate-50/50 space-y-2">
                  <div className="flex items-center justify-between">
                    <h4 className="text-xs font-bold text-slate-800">{d.dept}</h4>
                    <span className="px-2 py-0.5 rounded-full text-3xs font-bold bg-blue-100 text-blue-700">Active</span>
                  </div>
                  <p className="text-2xs text-slate-500">HOD: {d.head}</p>
                  <div className="pt-2 border-t border-slate-200/60 flex items-center justify-between text-2xs">
                    <span className="text-slate-600">Assets Assigned: <b>{deptItems.length}</b></span>
                    <span className="text-slate-600">Stock Value: <b>₹{totalVal.toLocaleString('en-IN')}</b></span>
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      )}

      {/* Tab 4: Low Stock Alerts */}
      {activeTab === 'low_stock' && (
        <div className="bg-white rounded-b-2xl border border-t-0 border-slate-200/80 shadow-xs p-6 space-y-4">
          <div className="flex items-center gap-2 p-3 bg-red-50 border border-red-200 rounded-xl text-red-700 text-xs font-semibold">
            <AlertTriangle className="w-5 h-5 flex-shrink-0" />
            <span>The following items have depleted or fallen below safety inventory reorder triggers.</span>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs border-collapse">
              <thead>
                <tr className="bg-slate-50 text-slate-500 font-bold border-b border-slate-200">
                  <th className="py-3 px-4">Item</th>
                  <th className="py-3 px-4">Department</th>
                  <th className="py-3 px-4">Available</th>
                  <th className="py-3 px-4">Min Trigger</th>
                  <th className="py-3 px-4">Estimated PO Cost</th>
                  <th className="py-3 px-4">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {lowStockItems.length === 0 ? (
                  <tr>
                    <td colSpan={6} className="py-8 text-center text-slate-400">
                      All inventory stock levels are healthy. No items below reorder threshold.
                    </td>
                  </tr>
                ) : (
                  lowStockItems.map((item) => (
                    <tr key={item.id} className="hover:bg-red-50/20">
                      <td className="py-3 px-4 font-bold text-slate-800">{item.name}</td>
                      <td className="py-3 px-4 text-slate-600">{item.department}</td>
                      <td className="py-3 px-4 font-black text-red-600">{item.current_stock} {item.unit}</td>
                      <td className="py-3 px-4 text-slate-500">{item.min_reorder_level} {item.unit}</td>
                      <td className="py-3 px-4 font-semibold text-slate-700">₹{(item.min_reorder_level * 2 * item.unit_price).toLocaleString('en-IN')}</td>
                      <td className="py-3 px-4">
                        <button
                          onClick={() => alert(`Purchase Order initiated for ${item.name}`)}
                          className="px-3 py-1 bg-red-600 text-white rounded-lg text-3xs font-bold uppercase hover:bg-red-700 transition"
                        >
                          Raise PO
                        </button>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Add New Item Modal */}
      {isAddModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 shadow-xl max-w-lg w-full p-6 space-y-4">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="text-sm font-bold text-slate-800">Add Inventory Product SKU</h3>
              <button onClick={() => setIsAddModalOpen(false)} className="text-slate-400 hover:text-slate-600 text-sm font-bold">✕</button>
            </div>

            <form onSubmit={handleAddItem} className="space-y-3">
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="text-3xs uppercase font-bold text-slate-500">Item SKU Code</label>
                  <input
                    type="text"
                    required
                    placeholder="e.g. MED-TAPE-005"
                    value={newItem.item_code}
                    onChange={(e) => setNewItem({ ...newItem, item_code: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
                  />
                </div>
                <div>
                  <label className="text-3xs uppercase font-bold text-slate-500">Category</label>
                  <select
                    value={newItem.category}
                    onChange={(e) => setNewItem({ ...newItem, category: e.target.value as any })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1 bg-white"
                  >
                    <option value="Consumable">Consumable</option>
                    <option value="Equipment">Equipment</option>
                    <option value="Rehab Supplies">Rehab Supplies</option>
                    <option value="Diagnostic">Diagnostic</option>
                    <option value="Apparel">Apparel</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="text-3xs uppercase font-bold text-slate-500">Item Name & Description</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Electrotherapy Conductive Gel 500ml"
                  value={newItem.name}
                  onChange={(e) => setNewItem({ ...newItem, name: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="text-3xs uppercase font-bold text-slate-500">Assigned Department</label>
                  <select
                    value={newItem.department}
                    onChange={(e) => setNewItem({ ...newItem, department: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1 bg-white"
                  >
                    <option value="Physiotherapy">Physiotherapy</option>
                    <option value="Strength & Conditioning">Strength & Conditioning</option>
                    <option value="Nutrition">Nutrition</option>
                    <option value="Psychology">Psychology</option>
                    <option value="Biomechanics">Biomechanics</option>
                  </select>
                </div>
                <div>
                  <label className="text-3xs uppercase font-bold text-slate-500">Measurement Unit</label>
                  <input
                    type="text"
                    required
                    placeholder="e.g. Bottles / Units / Packs"
                    value={newItem.unit}
                    onChange={(e) => setNewItem({ ...newItem, unit: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
                  />
                </div>
              </div>

              <div className="grid grid-cols-3 gap-3">
                <div>
                  <label className="text-3xs uppercase font-bold text-slate-500">Initial Stock</label>
                  <input
                    type="number"
                    min="0"
                    value={newItem.current_stock}
                    onChange={(e) => setNewItem({ ...newItem, current_stock: parseInt(e.target.value) || 0 })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
                  />
                </div>
                <div>
                  <label className="text-3xs uppercase font-bold text-slate-500">Min Reorder Level</label>
                  <input
                    type="number"
                    min="1"
                    value={newItem.min_reorder_level}
                    onChange={(e) => setNewItem({ ...newItem, min_reorder_level: parseInt(e.target.value) || 1 })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
                  />
                </div>
                <div>
                  <label className="text-3xs uppercase font-bold text-slate-500">Unit Price (₹)</label>
                  <input
                    type="number"
                    min="0"
                    value={newItem.unit_price}
                    onChange={(e) => setNewItem({ ...newItem, unit_price: parseFloat(e.target.value) || 0 })}
                    className="w-full px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold mt-1"
                  />
                </div>
              </div>

              <div className="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                <button
                  type="button"
                  onClick={() => setIsAddModalOpen(false)}
                  className="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700 shadow-sm"
                >
                  Save Item to Catalog
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};

