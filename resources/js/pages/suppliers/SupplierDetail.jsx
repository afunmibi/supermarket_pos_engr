import React, { useState, useEffect } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import api from '../../services/api';
import { formatCurrency, formatDate } from '../../utils/helpers';
import { ArrowLeft } from 'lucide-react';

const SupplierDetail = () => {
    const { id } = useParams();
    const navigate = useNavigate();
    const [supplier, setSupplier] = useState(null);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        api.get(`/suppliers/${id}`).then(res => {
            setSupplier(res.data?.data || res.data?.supplier || res.data);
        }).catch(() => {}).finally(() => setLoading(false));
    }, [id]);

    if (loading) return <div className="p-8 text-center text-gray-500">Loading...</div>;
    if (!supplier) return <div className="p-8 text-center text-gray-500">Not found</div>;

    return (
        <div className="space-y-6">
            <div className="flex items-center gap-3">
                <button onClick={() => navigate('/suppliers')} className="p-2 rounded-lg hover:bg-gray-100"><ArrowLeft className="w-5 h-5" /></button>
                <h1 className="text-2xl font-bold">{supplier.name}</h1>
            </div>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div className="card p-6">
                    <h3 className="font-semibold mb-3">Supplier Info</h3>
                    <div className="space-y-2 text-sm">
                        <p><span className="text-gray-500">Contact:</span> {supplier.contact_person || '-'}</p>
                        <p><span className="text-gray-500">Phone:</span> {supplier.phone || '-'}</p>
                        <p><span className="text-gray-500">Email:</span> {supplier.email || '-'}</p>
                        <p><span className="text-gray-500">Address:</span> {supplier.address || '-'}</p>
                    </div>
                </div>
                <div className="card p-6">
                    <h3 className="font-semibold mb-3">Recent Purchases</h3>
                    {(supplier.purchases || []).length === 0 ? (
                        <p className="text-gray-500 text-sm">No purchases yet</p>
                    ) : (
                        <div className="space-y-2">
                            {supplier.purchases?.slice(0, 5).map(purchase => (
                                <div key={purchase.id} className="flex justify-between text-sm border-b pb-2">
                                    <span>{purchase.reference || `#${purchase.id}`}</span>
                                    <span className="font-medium">{formatCurrency(purchase.total)}</span>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
};

export default SupplierDetail;
