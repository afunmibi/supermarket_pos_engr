import axios from 'axios';

// Create axios instance with base URL pointing to Laravel API
const api = axios.create({
    baseURL: '/api',
    timeout: 30000,
    headers: {
        'Content-Type': 'application/json',
    },
});

// Request interceptor - attach auth token
api.interceptors.request.use(
    (config) => {
        const token = localStorage.getItem('token');
        if (token) {
            config.headers.Authorization = `Bearer ${token}`;
        }
        return config;
    },
    (error) => Promise.reject(error)
);

// Response interceptor - handle errors and auth
api.interceptors.response.use(
    (response) => response,
    async (error) => {
        const originalRequest = error.config;

        // Handle 401 - token expired or invalid
        if (error.response?.status === 401 && !originalRequest._retry) {
            originalRequest._retry = true;

            // Try to refresh token or logout
            const user = JSON.parse(localStorage.getItem('user') || '{}');
            if (user) {
                // Could implement token refresh logic here
                // For now, redirect to login
                window.location.href = '/login';
            }
        }

        return Promise.reject(error);
    }
);

// API helper functions
export const apiService = {
    // GET request
    get: async (endpoint, config = {}) => {
        try {
            const response = await api.get(endpoint, config);
            return { success: true, data: response.data };
        } catch (error) {
            return handleAxiosError(error);
        }
    },

    // POST request
    post: async (endpoint, data, config = {}) => {
        try {
            const response = await api.post(endpoint, data, config);
            return { success: true, data: response.data };
        } catch (error) {
            return handleAxiosError(error);
        }
    },

    // PUT request
    put: async (endpoint, data, config = {}) => {
        try {
            const response = await api.put(endpoint, data, config);
            return { success: true, data: response.data };
        } catch (error) {
            return handleAxiosError(error);
        }
    },

    // DELETE request
    delete: async (endpoint, config = {}) => {
        try {
            const response = await api.delete(endpoint, config);
            return { success: true, data: response.data };
        } catch (error) {
            return handleAxiosError(error);
        }
    },

    // Upload file (multipart)
    upload: async (endpoint, formData) => {
        try {
            const response = await api.post(endpoint, formData, {
                headers: {
                    'Content-Type': 'multipart/form-data',
                },
            });
            return { success: true, data: response.data };
        } catch (error) {
            return handleAxiosError(error);
        }
    },
};

// Handle axios errors
const handleAxiosError = (error) => {
    if (error.response) {
        // Server responded with error
        const message =
            error.response.data?.message ||
            error.response.data?.error ||
            'An error occurred. Please try again.';
        return { success: false, message, status: error.response.status };
    } else if (error.request) {
        // No response received
        return { success: false, message: 'No response from server. Please check your connection.' };
    } else {
        // Something else caused the error
        return { success: false, message: error.message || 'An unexpected error occurred' };
    }
};

// Auth token management
export const AuthService = {
    login: async (email, password) => {
        const result = await apiService.post('/auth/login', { email, password });
        if (result.success && result.data?.token) {
            localStorage.setItem('token', result.data.token);
            localStorage.setItem('user', JSON.stringify(result.data.user));
        }
        return result;
    },

    logout: async () => {
        localStorage.removeItem('token');
        localStorage.removeItem('user');
        await apiService.post('/auth/logout');
    },

    getCurrentUser: async () => {
        const userStr = localStorage.getItem('user');
        return userStr ? JSON.parse(userStr) : null;
    },

    getToken: async () => {
        return localStorage.getItem('token');
    },

    isAuthenticated: async () => {
        const token = await AuthService.getToken();
        return !!token;
    },
};

// Currency formatting
export const NAIRA_SIGN = '\u20A6';

/**
 * The one currency symbol the app is allowed to render.
 *
 * Naira is the currency in use. A saved symbol can still arrive mangled from an
 * old import (an empty string or "?", the character the server uses when it
 * cannot encode a glyph), which is exactly what turned the naira on the receipt
 * into a question mark. Anything unusable falls back to ₦ for NGN.
 */
export const normalizeCurrencySymbol = (symbol, currency) => {
    const raw = typeof symbol === 'string' ? symbol.trim() : '';
    const code = String(currency || '').trim().toUpperCase();
    const unusable = raw === '' || raw === '?' || raw.includes('\uFFFD');

    if (!unusable) {
        return raw;
    }

    return code === '' || code === 'NGN' ? NAIRA_SIGN : code;
};

/** True when amounts should be printed with the naira sign. */
export const isNairaSymbol = (symbol, currency) => {
    const value = normalizeCurrencySymbol(symbol, currency);
    return value === NAIRA_SIGN || value.toUpperCase() === 'NGN';
};

export const formatCurrency = (amount, symbol = NAIRA_SIGN, currency) => {
    const prefix = normalizeCurrencySymbol(symbol, currency);

    if (amount === null || amount === undefined || amount === '') {
        return prefix + '0.00';
    }
    const num = typeof amount === 'number' ? amount : parseFloat(amount);
    if (isNaN(num)) {
        return prefix + '0.00';
    }
    return prefix + num.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
};

export const formatDate = (dateStr) => {
    if (!dateStr) return '';
    const date = new Date(dateStr);
    const day = date.getDate().toString().padStart(2, '0');
    const month = (date.getMonth() + 1).toString().padStart(2, '0');
    const year = date.getFullYear();
    return `${day}/${month}/${year}`;
};

export const formatDateTime = (dateStr) => {
    if (!dateStr) return '';
    const date = new Date(dateStr);
    const day = date.getDate().toString().padStart(2, '0');
    const month = (date.getMonth() + 1).toString().padStart(2, '0');
    const year = date.getFullYear();
    const hours = date.getHours().toString().padStart(2, '0');
    const minutes = date.getMinutes().toString().padStart(2, '0');
    return `${day}/${month}/${year} ${hours}:${minutes}`;
};

export const relativeTime = (dateStr) => {
    if (!dateStr) return '';
    const then = new Date(dateStr).getTime();
    if (Number.isNaN(then)) return '';

    const seconds = Math.round((Date.now() - then) / 1000);
    if (seconds < 60) return 'just now';

    const minutes = Math.round(seconds / 60);
    if (minutes < 60) return `${minutes} min ago`;

    const hours = Math.round(minutes / 60);
    if (hours < 24) return `${hours} hr${hours === 1 ? '' : 's'} ago`;

    const days = Math.round(hours / 24);
    if (days < 30) return `${days} day${days === 1 ? '' : 's'} ago`;

    const months = Math.round(days / 30);
    if (months < 12) return `${months} mo${months === 1 ? '' : 's'} ago`;

    return `${Math.round(months / 12)} yr ago`;
};

export const formatNumber = (num) => {
    if (num === null || num === undefined) return '0';
    return num.toLocaleString('en-NG');
};

// Debounce function
export const debounce = (func, wait) => {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func.apply(this, args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
};

// Get status color classes
export const getStatusColor = (status) => {
    switch (status) {
        case 'active':
            return 'bg-green-100 text-green-800 dark:bg-green-900/20';
        case 'inactive':
            return 'bg-red-100 text-red-800 dark:bg-red-900/20';
        case 'low_stock':
            return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20';
        case 'out_of_stock':
            return 'bg-red-100 text-red-800 dark:bg-red-900/20';
        case 'completed':
            return 'bg-green-100 text-green-800 dark:bg-green-900/20';
        case 'pending':
            return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/20';
        case 'void':
            return 'bg-gray-100 text-gray-800 dark:bg-gray-900/20';
        case 'returned':
            return 'bg-blue-100 text-blue-800 dark:bg-blue-900/20';
        default:
            return 'bg-gray-100 text-gray-800 dark:bg-gray-900/20';
    }
};

export const getProductStatusColor = (stock, minimumStock) => {
    if (stock <= 0) return 'out_of_stock';
    if (minimumStock > 0 && stock <= minimumStock) return 'low_stock';
    return 'in_stock';
};

export const clsx = (...values) => values.flat().filter(Boolean).join(' ');

// Nigerian business data
export const BUSINESS_NAME = 'Felix Drinks & Beverages';
export const CURRENCY_SYMBOL = '₦';
export const CURRENCY_FORMAT = 'NGN';

const NUMBER_ONES = [
    '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
    'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen',
    'Seventeen', 'Eighteen', 'Nineteen',
];

const NUMBER_TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

/**
 * Spells out the part of a number between 0 and 999.
 */
const groupToWords = (value) => {
    const group = Math.floor(value);
    if (group === 0) return '';

    const words = [];
    const hundreds = Math.floor(group / 100);
    const remainder = group % 100;

    if (hundreds > 0) {
        words.push(`${NUMBER_ONES[hundreds]} Hundred`);
    }

    if (remainder > 0) {
        if (hundreds > 0) words.push('and');
        if (remainder < 20) {
            words.push(NUMBER_ONES[remainder]);
        } else {
            const tensWord = NUMBER_TENS[Math.floor(remainder / 10)];
            const unitWord = NUMBER_ONES[remainder % 10];
            words.push([tensWord, unitWord].filter(Boolean).join('-'));
        }
    }

    return words.join(' ');
};

/**
 * Spells out a whole number in words, e.g. 528300 -> "Five Hundred and
 * Twenty-Eight Thousand Three Hundred".
 */
export const numberToWords = (value) => {
    const number = Math.floor(Math.abs(Number(value) || 0));
    if (number === 0) return 'Zero';

    const scales = ['', 'Thousand', 'Million', 'Billion', 'Trillion'];
    const parts = [];
    let remaining = number;
    let scaleIndex = 0;

    while (remaining > 0 && scaleIndex < scales.length) {
        const group = remaining % 1000;
        if (group > 0) {
            const words = groupToWords(group);
            parts.unshift(scales[scaleIndex] ? `${words} ${scales[scaleIndex]}` : words);
        }
        remaining = Math.floor(remaining / 1000);
        scaleIndex += 1;
    }

    return parts.join(' ');
};

/**
 * The amount written out the way a receipt shows it, including the kobo.
 */
export const amountInWords = (value, currencyName = 'Naira', subunitName = 'Kobo') => {
    const amount = Math.abs(Number(value) || 0);
    let whole = Math.floor(amount);
    let kobo = Math.round((amount - whole) * 100);

    // Rounding can push the kobo to 100; carry it into the whole amount.
    if (kobo === 100) {
        whole += 1;
        kobo = 0;
    }

    const parts = [`${numberToWords(whole)} ${currencyName}`];

    if (kobo > 0) {
        parts.push(`${numberToWords(kobo)} ${subunitName}`);
    }

    return `${parts.join(', ')} Only`;
};

export default { formatCurrency, formatDate, formatDateTime, formatNumber, debounce, getStatusColor, getProductStatusColor, numberToWords, amountInWords, normalizeCurrencySymbol, isNairaSymbol, NAIRA_SIGN };