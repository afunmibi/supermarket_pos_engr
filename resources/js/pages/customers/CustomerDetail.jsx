import React, { useState, useEffect } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import api from '../../services/api';
import { formatCurrency, formatDate } from '../../utils/helpers';
import { ArrowLeft } from 'lucide-react';

const CustomerDetail = () => {
    const { id } = useParams();
    const navigate = useNavigate();
    const [customer, setCustomer] = useState(null);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        api.get(`/customers/${id}`).then(res => {
            setCustomer(res.data?.data || res.data?.customer || res.data);
        }).catch(() => {}).finally(() => setLoading(false));
    }, [id]);

    if (loading) return <div className="p-8 text-center text-gray-500">Loading...</div>;
    if (!customer) return <div className="p-8 text-center text-gray-500">Not found</div>;

    return (
        <div className="space-y-6">
            <div className="flex items-center gap-3">
                <button onClick={() => navigate('/customers')} className="p-2 rounded-lg hover:bg-gray-100"><ArrowLeft className="w-5 h-5" /></button>
                <h1 className="text-2xl font-bold">{customer.name}</h1>
            </div>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div className="card p-6">
                    <h3 className="font-semibold mb-3">Customer Info</h3>
                    <div className="space-y-2 text-sm">
                        <p><span className="text-gray-500">Email:</span> {customer.email || '-'}</p>
                        <p><span className="text-gray-500">Phone:</span> {customer.phone || '-'}</p>
                        <p><span className="text-gray-500">Address:</span> {customer.address || '-'}</p>
                        <p><span className="text-gray-500">Total Spent:</span> {formatCurrency(customer.total_purchases || customer.totalPurchases || 0)}</p>
                    </div>
                </div>
                <div className="card p-6">
                    <h3 className="font-semibold mb-3">Recent Sales</h3>
                    {(customer.sales || []).length === 0 ? (
                        <p className="text-gray-500 text-sm">No sales yet</p>
                    ) : (
                        <div className="space-y-2">
                            {customer.sales?.slice(0, 5).map(sale => (
                                <div key={sale.id} className="flex justify-between text-sm border-b pb-2">
                                    <span>{sale.receipt_number || `#${sale.id}`}</span>
                                    <span className="font-medium">{formatCurrency(sale.total)}</span>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
};

export default CustomerDetail;
