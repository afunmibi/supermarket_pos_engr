import React, { Suspense, lazy } from 'react';
import { Navigate, Route, Routes } from 'react-router-dom';
import Layout from '../components/Layout';
import RequirePermission from '../components/RequirePermission';

const Login = lazy(() => import('../pages/auth/Login'));
const Dashboard = lazy(() => import('../pages/dashboard/Dashboard'));
const POS = lazy(() => import('../pages/sales/POS'));
const SalesList = lazy(() => import('../pages/sales/SalesList'));
const SaleDetail = lazy(() => import('../pages/sales/SaleDetail'));
const ProductList = lazy(() => import('../pages/products/ProductList'));
const ProductCreate = lazy(() => import('../pages/products/ProductCreate'));
const ProductEdit = lazy(() => import('../pages/products/ProductEdit'));
const BranchPrices = lazy(() => import('../pages/products/BranchPrices'));
const CategoryList = lazy(() => import('../pages/categories/CategoryList'));
const BrandList = lazy(() => import('../pages/brands/BrandList'));
const SupplierList = lazy(() => import('../pages/suppliers/SupplierList'));
const SupplierDetail = lazy(() => import('../pages/suppliers/SupplierDetail'));
const CustomerList = lazy(() => import('../pages/customers/CustomerList'));
const CustomerDetail = lazy(() => import('../pages/customers/CustomerDetail'));
const PurchaseList = lazy(() => import('../pages/purchases/PurchaseList'));
const PurchaseCreate = lazy(() => import('../pages/purchases/PurchaseCreate'));
const ExpenseList = lazy(() => import('../pages/expenses/ExpenseList'));
const SalaryList = lazy(() => import('../pages/salaries/SalaryList'));
const InventoryPage = lazy(() => import('../pages/inventory/InventoryPage'));
const StockTransferList = lazy(() => import('../pages/stock-transfers/StockTransferList'));
const ReportPage = lazy(() => import('../pages/reports/ReportPage'));
const BranchList = lazy(() => import('../pages/branches/BranchList'));
const BankAccountsPage = lazy(() => import('../pages/banks/BankAccountsPage'));
const NotificationsPage = lazy(() => import('../pages/notifications/NotificationsPage'));
const ChatPage = lazy(() => import('../pages/chat/ChatPage'));
const TodoList = lazy(() => import('../pages/todos/TodoList'));
const AuditTrailPage = lazy(() => import('../pages/audit-trail/AuditTrailPage'));
const UsersPage = lazy(() => import('../pages/users/UsersPage'));
const SettingsPage = lazy(() => import('../pages/settings/SettingsPage'));

export const ROUTES = {
  LAUNCH: '/',
  LOGIN: '/login',
  DASHBOARD: '/dashboard',
  POS: '/pos',
  SALES: '/sales',
  SALE_DETAIL: (id) => `/sales/${id}`,
  PRODUCTS: '/products',
  PRODUCT_CREATE: '/products/create',
  PRODUCT_EDIT: (id) => `/products/${id}/edit`,
  PRODUCT_BRANCH_PRICES: (id) => `/products/${id}/branch-prices`,
  CATEGORIES: '/categories',
  BRANDS: '/brands',
  SUPPLIERS: '/suppliers',
  SUPPLIER_DETAIL: (id) => `/suppliers/${id}`,
  CUSTOMERS: '/customers',
  CUSTOMER_DETAIL: (id) => `/customers/${id}`,
  PURCHASES: '/purchases',
  PURCHASE_CREATE: '/purchases/create',
  EXPENSES: '/expenses',
  SALARIES: '/salaries',
  STOCK_TRANSFER_LIST: '/transfers',
  INVENTORY: '/inventory',
  REPORTS: '/reports',
  BRANCHES: '/branches',
  BANK_ACCOUNTS: '/banks',
  NOTIFICATIONS: '/notifications',
  CHAT: '/chat',
  TODO_LIST: '/todos',
  AUDIT_TRAIL: '/audit-trail',
  USERS: '/users',
  SETTINGS: '/settings',
};

/**
 * A page is only mounted when the role holds the permission the API also
 * enforces, so the UI and the server agree on who may open what.
 */
const Page = ({ permission, children }) => (
  <RequirePermission permission={permission}>{children}</RequirePermission>
);

const AppRoutes = () => (
  <Routes>
    <Route path="/login" element={<Login />} />

    <Route path="/" element={<Layout />}>
      <Route index element={<Navigate to={ROUTES.DASHBOARD} replace />} />

      <Route path="dashboard" element={<Page permission="dashboard.view"><Dashboard /></Page>} />

      <Route path="pos" element={<Page permission="pos.access"><POS /></Page>} />

      <Route path="sales" element={<Page permission="sales.view"><SalesList /></Page>} />
      <Route path="sales/:id" element={<Page permission="sales.view"><SaleDetail /></Page>} />

      <Route path="products" element={<Page permission="products.view"><ProductList /></Page>} />
      <Route path="products/create" element={<Page permission="products.create"><ProductCreate /></Page>} />
      <Route path="products/:id/edit" element={<Page permission="products.edit"><ProductEdit /></Page>} />
      <Route path="products/:id/branch-prices" element={<Page permission="products.edit"><BranchPrices /></Page>} />

      <Route path="categories" element={<Page permission="categories.view"><CategoryList /></Page>} />
      <Route path="brands" element={<Page permission="brands.view"><BrandList /></Page>} />

      <Route path="suppliers" element={<Page permission="suppliers.view"><SupplierList /></Page>} />
      <Route path="suppliers/:id" element={<Page permission="suppliers.view"><SupplierDetail /></Page>} />

      <Route path="customers" element={<Page permission="customers.view"><CustomerList /></Page>} />
      <Route path="customers/:id" element={<Page permission="customers.view"><CustomerDetail /></Page>} />

      <Route path="purchases" element={<Page permission="purchases.view"><PurchaseList /></Page>} />
      <Route path="purchases/create" element={<Page permission="purchases.create"><PurchaseCreate /></Page>} />

      <Route path="expenses" element={<Page permission="expenses.view"><ExpenseList /></Page>} />
      <Route path="salaries" element={<Page permission="expenses.view"><SalaryList /></Page>} />

      <Route path="transfers" element={<Page permission="transfers.receive"><StockTransferList /></Page>} />

      <Route path="inventory" element={<Page permission="inventory.adjust"><InventoryPage /></Page>} />

      <Route path="reports" element={<Page permission="reports.sales"><ReportPage /></Page>} />

      <Route path="branches" element={<Page permission="branches.view"><BranchList /></Page>} />
      <Route path="banks" element={<Page permission="branches.view"><BankAccountsPage /></Page>} />

      <Route path="notifications" element={<Page permission="notifications.view"><NotificationsPage /></Page>} />
      <Route path="chat" element={<Page permission="chat.view"><ChatPage /></Page>} />
      <Route path="todos" element={<Page permission="todos.manage"><TodoList /></Page>} />

      <Route path="audit-trail" element={<Page permission="settings.view"><AuditTrailPage /></Page>} />
      <Route path="users" element={<Page permission="users.view"><UsersPage /></Page>} />
      <Route path="settings" element={<Page permission="settings.view"><SettingsPage /></Page>} />
    </Route>

    <Route path="*" element={<Navigate to={ROUTES.DASHBOARD} replace />} />
  </Routes>
);

export default AppRoutes;
