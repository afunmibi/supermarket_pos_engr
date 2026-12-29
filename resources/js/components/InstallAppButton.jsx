import React, { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { Download, Smartphone, Monitor, Share, PlusSquare, MoreVertical, CheckCircle2, X, RefreshCw } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { useToast } from '../context/ToastContext';
import {
  canTriggerNativeInstall,
  getDevicePlatform,
  isStandaloneMode,
  subscribePwa,
  triggerNativeInstall,
} from '../utils/pwa';

export default function InstallAppButton({ className = '' }) {
  const { user, isAdmin } = useAuth();
  const { toast } = useToast();
  const [standalone, setStandalone] = useState(() => isStandaloneMode());
  const [nativeReady, setNativeReady] = useState(() => canTriggerNativeInstall());
  const [guideOpen, setGuideOpen] = useState(false);
  const [installing, setInstalling] = useState(false);

  const detectedPlatform = getDevicePlatform();
  const isDesktop = detectedPlatform === 'desktop';
  const defaultTab = detectedPlatform === 'ios' ? 'ios' : detectedPlatform === 'android' ? 'android' : 'desktop';
  const [tab, setTab] = useState(defaultTab);

  useEffect(() => {
    const sync = () => {
      setStandalone(isStandaloneMode());
      setNativeReady(canTriggerNativeInstall());
    };
    const unsubscribe = subscribePwa(sync);
    const mq = window.matchMedia?.('(display-mode: standalone)');
    mq?.addEventListener?.('change', sync);
    return () => {
      unsubscribe();
      mq?.removeEventListener?.('change', sync);
    };
  }, []);

  // Shown to admins and branch managers; hidden automatically when already running as an installed app
  const isBranchManager = (user?.roles || []).some((r) => ['manager', 'branch_manager'].includes(r.name));
  const canInstallApp = isAdmin() || isBranchManager;

  if (!canInstallApp || standalone) {
    return null;
  }

  const handleClick = async () => {
    if (canTriggerNativeInstall()) {
      setInstalling(true);
      try {
        const result = await triggerNativeInstall();
        if (result?.outcome === 'accepted') {
          toast({
            title: 'App installed!',
            description: isDesktop
              ? 'T-O Glamour POS has been installed as a desktop app.'
              : 'T-O Glamour POS has been added to your home screen.',
            type: 'success',
          });
        }
      } finally {
        setInstalling(false);
      }
      return;
    }

    setTab(defaultTab);
    setGuideOpen(true);
  };

  const isInsecureHttp =
    typeof window !== 'undefined' &&
    window.location.protocol === 'http:' &&
    window.location.hostname !== 'localhost' &&
    window.location.hostname !== '127.0.0.1';

  const buttonLabel = installing
    ? 'Installing…'
    : isDesktop
      ? 'Install Desktop App'
      : 'Install Mobile App';

  return (
    <>
      <button
        type="button"
        onClick={handleClick}
        disabled={installing}
        className={
          className ||
          'inline-flex items-center justify-center gap-2 rounded-xl bg-white px-3.5 py-2 text-xs font-bold text-[#1e3a8a] shadow-sm transition hover:bg-blue-50 disabled:opacity-60'
        }
      >
        {nativeReady ? (
          <Download className="h-3.5 w-3.5" />
        ) : isDesktop ? (
          <Monitor className="h-3.5 w-3.5" />
        ) : (
          <Smartphone className="h-3.5 w-3.5" />
        )}
        {buttonLabel}
      </button>

      {guideOpen &&
        createPortal(
          <div
            className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-3 sm:p-4 backdrop-blur-sm"
            onClick={(e) => {
              if (e.target === e.currentTarget) setGuideOpen(false);
            }}
          >
            <div className="flex max-h-[90dvh] w-full max-w-md flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white text-gray-900 shadow-2xl">
              <div className="shrink-0 bg-gradient-to-r from-[#0f172a] to-[#1e40af] px-5 py-4 text-white">
                <div className="flex items-start justify-between gap-3">
                  <div className="flex items-center gap-3">
                    <img
                      src="/icons/icon-192.png"
                      alt="TOG POS"
                      className="h-11 w-11 rounded-xl border border-white/20 shadow-sm"
                    />
                    <div>
                      <h2 className="text-base font-bold leading-tight">Install T-O Glamour POS</h2>
                      <p className="mt-0.5 text-xs text-white/80">
                        Desktop, Android &amp; iPhone — with live auto-updates
                      </p>
                    </div>
                  </div>
                  <button
                    type="button"
                    onClick={() => setGuideOpen(false)}
                    className="rounded-lg p-1 text-white/80 hover:bg-white/15 hover:text-white"
                    aria-label="Close install guide"
                  >
                    <X className="h-5 w-5" />
                  </button>
                </div>
              </div>

              <div className="flex-1 overflow-y-auto p-5 space-y-4">
                <div className="grid grid-cols-3 gap-1 rounded-xl bg-gray-100 p-1">
                  <button
                    type="button"
                    onClick={() => setTab('desktop')}
                    className={`rounded-lg py-2 text-xs font-bold transition ${
                      tab === 'desktop'
                        ? 'bg-white text-[#1e3a8a] shadow-sm'
                        : 'text-gray-600 hover:text-gray-900'
                    }`}
                  >
                    Desktop
                  </button>
                  <button
                    type="button"
                    onClick={() => setTab('android')}
                    className={`rounded-lg py-2 text-xs font-bold transition ${
                      tab === 'android'
                        ? 'bg-white text-[#1e3a8a] shadow-sm'
                        : 'text-gray-600 hover:text-gray-900'
                    }`}
                  >
                    Android
                  </button>
                  <button
                    type="button"
                    onClick={() => setTab('ios')}
                    className={`rounded-lg py-2 text-xs font-bold transition ${
                      tab === 'ios'
                        ? 'bg-white text-[#1e3a8a] shadow-sm'
                        : 'text-gray-600 hover:text-gray-900'
                    }`}
                  >
                    iPhone / iPad
                  </button>
                </div>

                {tab === 'desktop' ? (
                  <ol className="space-y-3 text-sm text-gray-700">
                    <li className="flex items-start gap-3">
                      <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-[#1e3a8a]">
                        1
                      </span>
                      <div>
                        Open this dashboard in <strong>Google Chrome</strong> or <strong>Microsoft Edge</strong> on your laptop or desktop computer.
                      </div>
                    </li>
                    <li className="flex items-start gap-3">
                      <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-[#1e3a8a]">
                        2
                      </span>
                      <div>
                        Click the{' '}
                        <span className="inline-flex items-center gap-1 rounded bg-gray-100 px-1.5 py-0.5 text-xs font-semibold">
                          <Download className="h-3.5 w-3.5 text-blue-600" /> Install
                        </span>{' '}
                        icon on the right side of the address bar (or open the browser{' '}
                        <span className="inline-flex items-center gap-0.5 rounded bg-gray-100 px-1.5 py-0.5 text-xs font-semibold">
                          <MoreVertical className="h-3.5 w-3.5 text-gray-700" /> menu
                        </span>{' '}
                        → <strong>Cast, save, and share</strong> / <strong>Apps</strong> → <strong>Install T-O Glamour POS</strong>).
                      </div>
                    </li>
                    <li className="flex items-start gap-3">
                      <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-[#1e3a8a]">
                        3
                      </span>
                      <div>
                        Click <strong>Install</strong>. <strong>TOG POS</strong> will open in its own desktop window with a shortcut on your Desktop / Start Menu.
                      </div>
                    </li>
                  </ol>
                ) : tab === 'ios' ? (
                  <ol className="space-y-3 text-sm text-gray-700">
                    <li className="flex items-start gap-3">
                      <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-[#1e3a8a]">
                        1
                      </span>
                      <div>
                        Open this dashboard in <strong>Safari</strong> and tap the{' '}
                        <span className="inline-flex items-center gap-1 rounded bg-gray-100 px-1.5 py-0.5 text-xs font-semibold">
                          <Share className="h-3.5 w-3.5 text-blue-600" /> Share
                        </span>{' '}
                        button at the bottom of the screen.
                      </div>
                    </li>
                    <li className="flex items-start gap-3">
                      <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-[#1e3a8a]">
                        2
                      </span>
                      <div>
                        Scroll down and tap{' '}
                        <span className="inline-flex items-center gap-1 rounded bg-gray-100 px-1.5 py-0.5 text-xs font-semibold">
                          <PlusSquare className="h-3.5 w-3.5 text-gray-700" /> Add to Home Screen
                        </span>
                        .
                      </div>
                    </li>
                    <li className="flex items-start gap-3">
                      <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-[#1e3a8a]">
                        3
                      </span>
                      <div>
                        Tap <strong>Add</strong> in the top-right corner. The <strong>TOG POS</strong> icon will appear on your home screen.
                      </div>
                    </li>
                  </ol>
                ) : (
                  <ol className="space-y-3 text-sm text-gray-700">
                    <li className="flex items-start gap-3">
                      <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-[#1e3a8a]">
                        1
                      </span>
                      <div>
                        Open this dashboard in <strong>Google Chrome</strong> and tap the{' '}
                        <span className="inline-flex items-center gap-0.5 rounded bg-gray-100 px-1.5 py-0.5 text-xs font-semibold">
                          <MoreVertical className="h-3.5 w-3.5 text-gray-700" /> menu
                        </span>{' '}
                        at the top right.
                      </div>
                    </li>
                    <li className="flex items-start gap-3">
                      <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-[#1e3a8a]">
                        2
                      </span>
                      <div>
                        Tap <strong>Install app</strong> or <strong>Add to Home screen</strong>.
                      </div>
                    </li>
                    <li className="flex items-start gap-3">
                      <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-[#1e3a8a]">
                        3
                      </span>
                      <div>
                        Tap <strong>Install</strong> to place <strong>TOG POS</strong> right on your phone&apos;s home screen.
                      </div>
                    </li>
                  </ol>
                )}

                <div className="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-900 space-y-1">
                  <p className="flex items-center gap-1.5 font-bold">
                    <RefreshCw className="h-3.5 w-3.5 shrink-0 text-emerald-700" />
                    Always up to date
                  </p>
                  <p className="text-emerald-800">
                    Works anywhere you have internet. Whenever the system is updated, your desktop and mobile app updates automatically — no re-downloading needed.
                  </p>
                </div>

                {isInsecureHttp && (
                  <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                    <strong>Note:</strong> One-click installation requires an <strong>HTTPS</strong> site URL. Once accessed on your live HTTPS domain, Chrome and Edge will prompt directly.
                  </div>
                )}
              </div>

              <div className="shrink-0 border-t border-gray-100 bg-gray-50 px-5 py-3">
                <button
                  type="button"
                  onClick={() => setGuideOpen(false)}
                  className="btn-primary w-full py-2.5 text-sm font-bold flex items-center justify-center gap-1.5"
                >
                  <CheckCircle2 className="h-4 w-4" /> Got it
                </button>
              </div>
            </div>
          </div>,
          document.body
        )}
    </>
  );
}
