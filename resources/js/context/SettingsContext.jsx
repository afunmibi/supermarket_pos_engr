import React, { createContext, useContext, useState, useEffect, useCallback } from 'react';
import api from '../services/api';
import { useAuth } from './AuthContext';
import { normalizeCurrencySymbol, isNairaSymbol } from '../utils/helpers';

const SettingsContext = createContext();

export const SettingsProvider = ({ children }) => {
    const { user } = useAuth();
    const [business, setBusiness] = useState(() => {
        try {
            const raw = localStorage.getItem('pos_business_branding');
            return raw ? JSON.parse(raw) : null;
        } catch {
            return null;
        }
    });
    const [settings, setSettings] = useState(() => {
        try {
            const raw = localStorage.getItem('pos_business_settings');
            return raw ? JSON.parse(raw) : {};
        } catch {
            return {};
        }
    });
    const [loading, setLoading] = useState(false);

    const refresh = useCallback(async () => {
        try {
            const endpoint = user ? '/settings/business' : '/settings/public/business';
            // The public endpoint is called before login, so it must not send a
            // token or trigger the 401 sign-out redirect.
            const res = await api.get(endpoint, user ? {} : { skipAuth: true });
            const data = res.data?.data || {};
            if (data.business) {
                setBusiness(data.business);
                try { localStorage.setItem('pos_business_branding', JSON.stringify(data.business)); } catch {}
            }
            if (data.settings) {
                setSettings(data.settings);
                try { localStorage.setItem('pos_business_settings', JSON.stringify(data.settings)); } catch {}
            }
            return data;
        } catch (err) {
            return null;
        }
    }, [user]);

    useEffect(() => {
        refresh();
    }, [refresh]);

    const logoSrc = business?.logo
        ? (business.logo.startsWith('http') ? business.logo : `/storage/${business.logo}`)
        : null;
    const faviconSrc = business?.favicon
        ? (business.favicon.startsWith('http') ? business.favicon : `/storage/${business.favicon}`)
        : null;

    // Branding is global: the tab title and favicon follow the saved business settings.
    useEffect(() => {
        if (business?.name) {
            document.title = `${business.name} — Point of Sale`;
        }

        if (faviconSrc) {
            let link = document.querySelector('link[rel="icon"]');

            if (!link) {
                link = document.createElement('link');
                link.rel = 'icon';
                document.head.appendChild(link);
            }

            link.href = faviconSrc;
        }
    }, [business?.name, faviconSrc]);

    const save = async (payload) => {
        const res = await api.put('/settings/business', payload);
        const data = res.data?.data || null;
        if (data) setBusiness(data);
        return res.data;
    };

    const currency = business?.currency || 'NGN';
    const currencySymbol = normalizeCurrencySymbol(business?.currency_symbol, currency);
    const naira = isNairaSymbol(business?.currency_symbol, currency);

    const value = {
        business,
        settings,
        logoSrc,
        faviconSrc,
        currencySymbol,
        currency,
        naira,
        loading,
        refresh,
        save,
    };

    return <SettingsContext.Provider value={value}>{children}</SettingsContext.Provider>;
};

export const useSettings = () => useContext(SettingsContext);
