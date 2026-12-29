import React, { createContext, useContext, useState, useEffect } from 'react';
import api from '../services/api';

const AuthContext = createContext();

export const AuthProvider = ({ children }) => {
    const [token, setToken] = useState(() => localStorage.getItem('token'));
    const [user, setUser] = useState(() => {
        try {
            const raw = localStorage.getItem('user');
            return raw ? JSON.parse(raw) : null;
        } catch {
            return null;
        }
    });
    const [initializing, setInitializing] = useState(() => {
        // If we have both token and cached user, don't block the UI with a full-page spinner
        const storedToken = localStorage.getItem('token');
        const storedUser = localStorage.getItem('user');
        return Boolean(storedToken && !storedUser);
    });

    useEffect(() => {
        const storedToken = localStorage.getItem('token');
        if (!storedToken) {
            setInitializing(false);
            return;
        }

        api.get('/auth/user').then(res => {
            const u = res.data?.data?.user || res.data?.data || res.data?.user || res.data;
            if (u) {
                setUser(u);
                localStorage.setItem('user', JSON.stringify(u));
            }
        }).catch((err) => {
            // Only log out on an actual 401; ignore transient/network errors
            if (err.response?.status === 401) {
                localStorage.removeItem('token');
                localStorage.removeItem('user');
                setToken(null);
                setUser(null);
            }
        }).finally(() => {
            setInitializing(false);
        });
    }, []);

    const login = async (email, password) => {
        try {
            const res = await api.post('/auth/login', { email, password });
            const body = res.data;
            const token = body?.data?.token;
            const user = body?.data?.user;
            if (token) {
                setToken(token);
                setUser(user);
                localStorage.setItem('token', token);
                localStorage.setItem('user', JSON.stringify(user));
                return { success: true, data: body.data };
            }
            return { success: false, message: body.message || 'Login failed' };
        } catch (err) {
            const data = err.response?.data;
            const fieldError = data?.errors ? Object.values(data.errors)[0]?.[0] : null;

            return { success: false, message: fieldError || data?.message || 'Invalid credentials' };
        }
    };

    const logout = async () => {
        try { await api.post('/auth/logout'); } catch {}
        setToken(null);
        setUser(null);
        localStorage.removeItem('token');
        localStorage.removeItem('user');
    };

    const isAdmin = () => {
        if (!user?.roles) return false;
        return user.roles.some(r => r.name === 'super_admin' || r.name === 'admin');
    };

    const hasPermission = (permission) => {
        if (!permission) return true;
        if (isAdmin()) return true;

        const roleGrants = (user?.roles || []).some(role =>
            (role.permissions || []).some(p => p.name === permission)
        );
        const directGrants = (user?.permissions || []).some(p => p.name === permission);

        return roleGrants || directGrants;
    };

    const hasAnyPermission = (permissions = []) => permissions.some(p => hasPermission(p));

    const value = { user, token, initializing, login, logout, hasPermission, hasAnyPermission, isAdmin };

    return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
};

export const useAuth = () => useContext(AuthContext);
