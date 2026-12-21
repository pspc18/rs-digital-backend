import { useQuery } from '@tanstack/react-query';
import {
  Activity,
  AlertTriangle,
  BarChart3,
  Bell,
  Building2,
  Cpu,
  CreditCard,
  FileText,
  Layers,
  LayoutDashboard,
  LogOut,
  Settings,
  Share2,
  Users,
} from 'lucide-react';
import React, { useState } from 'react';
import { adminApi, getAdminToken, setAdminToken } from './lib/api';

type SectionKey =
  | 'overview'
  | 'users'
  | 'businesses'
  | 'subscriptions'
  | 'ai-providers'
  | 'ai-usage'
  | 'generation-jobs'
  | 'failed-jobs'
  | 'queues'
  | 'social'
  | 'notifications'
  | 'reports'
  | 'audit-logs'
  | 'settings';

const NAV_ITEMS: Array<{ key: SectionKey; label: string; icon: React.ComponentType<{ className?: string }> }> = [
  { key: 'overview', label: 'Overview', icon: LayoutDashboard },
  { key: 'users', label: 'Users', icon: Users },
  { key: 'businesses', label: 'Businesses', icon: Building2 },
  { key: 'subscriptions', label: 'Subscriptions', icon: CreditCard },
  { key: 'ai-providers', label: 'AI Providers', icon: Cpu },
  { key: 'ai-usage', label: 'AI Usage & Costs', icon: BarChart3 },
  { key: 'generation-jobs', label: 'Generation Jobs', icon: Activity },
  { key: 'failed-jobs', label: 'Failed Jobs', icon: AlertTriangle },
  { key: 'queues', label: 'Queue Monitoring', icon: Layers },
  { key: 'social', label: 'Social Integrations', icon: Share2 },
  { key: 'notifications', label: 'Notifications', icon: Bell },
  { key: 'reports', label: 'Reports & Analytics', icon: BarChart3 },
  { key: 'audit-logs', label: 'Audit Logs', icon: FileText },
  { key: 'settings', label: 'System Settings', icon: Settings },
];

function LoginView({ onSuccess }: { onSuccess: () => void }) {
  const [phone, setPhone] = useState('+1');
  const [otp, setOtp] = useState('');
  const [step, setStep] = useState<'phone' | 'otp'>('phone');
  const [error, setError] = useState<string | null>(null);

  const requestOtp = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    try {
      await adminApi('/auth/otp/request', {
        method: 'POST',
        body: JSON.stringify({ phone_e164: phone }),
      });
      setStep('otp');
    } catch (err: any) {
      setError(err.message);
    }
  };

  const verifyOtp = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    try {
      const res = await adminApi<{ token: string }>('/auth/otp/verify', {
        method: 'POST',
        body: JSON.stringify({
          phone_e164: phone,
          otp,
          device_uuid: 'admin-web-console',
          platform: 'web',
          device_name: 'Admin Browser',
        }),
      });
      setAdminToken(res.token);
      onSuccess();
    } catch (err: any) {
      setError(err.message);
    }
  };

  return (
    <div className="min-h-screen flex items-center justify-center bg-slate-950 p-6">
      <div className="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-8 shadow-xl">
        <h1 className="text-2xl font-bold text-white">RS Digital Admin</h1>
        <p className="mt-1 text-sm text-slate-400">Super-Admin RBAC Console</p>

        {error && <div className="mt-4 rounded-lg bg-red-500/10 border border-red-500/30 p-3 text-sm text-red-400">{error}</div>}

        {step === 'phone' ? (
          <form onSubmit={requestOtp} className="mt-6 space-y-4">
            <div>
              <label className="block text-xs font-semibold uppercase text-slate-400">Admin Phone (E.164)</label>
              <input
                value={phone}
                onChange={(e) => setPhone(e.target.value)}
                className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-white"
                placeholder="+15551234567"
              />
            </div>
            <button type="submit" className="w-full rounded-lg bg-blue-600 py-2.5 font-semibold text-white hover:bg-blue-500">
              Send OTP
            </button>
          </form>
        ) : (
          <form onSubmit={verifyOtp} className="mt-6 space-y-4">
            <div>
              <label className="block text-xs font-semibold uppercase text-slate-400">OTP Code</label>
              <input
                value={otp}
                onChange={(e) => setOtp(e.target.value)}
                className="mt-1 w-full rounded-lg border border-slate-700 bg-slate-800 px-3 py-2 text-white"
                placeholder="1234"
              />
            </div>
            <button type="submit" className="w-full rounded-lg bg-blue-600 py-2.5 font-semibold text-white hover:bg-blue-500">
              Sign In
            </button>
          </form>
        )}
      </div>
    </div>
  );
}

export default function App() {
  const [authed, setAuthed] = useState(!!getAdminToken());
  const [section, setSection] = useState<SectionKey>('overview');

  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['admin', section],
    enabled: authed,
    queryFn: () => adminApi<Record<string, any>>(`/admin/${section}`),
  });

  if (!authed) {
    return <LoginView onSuccess={() => setAuthed(true)} />;
  }

  return (
    <div className="flex min-h-screen bg-slate-950 text-slate-100">
      <aside className="w-64 border-r border-slate-800 bg-slate-900/70 p-4 flex flex-col">
        <div className="mb-6 px-2">
          <div className="text-lg font-bold text-white">RS Digital</div>
          <div className="text-xs text-sky-400 font-medium">SaaS Operations Console</div>
        </div>
        <nav className="flex-1 space-y-1">
          {NAV_ITEMS.map(({ key, label, icon: Icon }) => (
            <button
              key={key}
              onClick={() => setSection(key)}
              className={`w-full flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition ${
                section === key
                  ? 'bg-blue-600 text-white'
                  : 'text-slate-400 hover:bg-slate-800 hover:text-slate-100'
              }`}
            >
              <Icon className="h-4 w-4" />
              {label}
            </button>
          ))}
        </nav>
        <button
          onClick={() => {
            setAdminToken(null);
            setAuthed(false);
          }}
          className="mt-4 flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-red-400 hover:bg-red-500/10"
        >
          <LogOut className="h-4 w-4" />
          Sign Out
        </button>
      </aside>

      <main className="flex-1 p-8 overflow-y-auto">
        <div className="flex items-center justify-between mb-6">
          <h2 className="text-2xl font-bold capitalize">{section.replace('-', ' ')}</h2>
          <button
            onClick={() => refetch()}
            className="rounded-lg border border-slate-700 bg-slate-800 px-3 py-1.5 text-xs font-medium hover:bg-slate-700"
          >
            Refresh
          </button>
        </div>

        {isLoading && <div className="text-slate-400">Loading {section}...</div>}
        {error && (
          <div className="rounded-xl border border-red-500/30 bg-red-500/10 p-4 text-red-300">
            {(error as Error).message}
          </div>
        )}
        {!isLoading && !error && data && (
          <div className="rounded-xl border border-slate-800 bg-slate-900 p-6">
            <pre className="text-xs text-slate-300 overflow-x-auto">{JSON.stringify(data, null, 2)}</pre>
          </div>
        )}
      </main>
    </div>
  );
}
