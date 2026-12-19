import { Head, Link, router } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { Pagination } from '../../components/ui'

const statuses = ['pending', 'under_review', 'admitted', 'rejected', 'withdrawn']
export default function AdmissionsIndex({ admissions, filters = {} }) {
    const [status, setStatus] = useState(filters.status || '')
    const apply = value => { setStatus(value); router.get('/admin/admissions', value ? { status: value } : {}, { preserveState: true, replace: true }) }
    return <>
        <Head title="Admissions" />
        <AdminLayout title="Admissions">
            <div className="space-y-5">
                <div className="page-header"><div><h2 className="page-title">Admissions</h2><p className="page-subtitle">{admissions.total} applications</p></div><Link href="/admin/admissions/create" className="btn-primary">New application</Link></div>
                <div className="card p-4"><label className="text-sm font-medium">Status <select value={status} onChange={e => apply(e.target.value)} className="form-select ml-2"><option value="">All</option>{statuses.map(s => <option key={s} value={s}>{s.replace('_', ' ')}</option>)}</select></label></div>
                <div className="card overflow-x-auto"><table className="w-full text-sm"><thead className="bg-slate-50 text-slate-500"><tr><th className="p-3 text-left">Reference</th><th className="p-3 text-left">Applicant</th><th className="p-3 text-left">Intended class</th><th className="p-3 text-left">Guardian</th><th className="p-3 text-left">Status</th><th className="p-3 text-right"> </th></tr></thead><tbody className="divide-y divide-slate-100">
                    {admissions.data.length ? admissions.data.map(a => <tr key={a.id}><td className="p-3 font-mono text-xs">{a.reference_number}</td><td className="p-3 font-medium">{a.full_name}</td><td className="p-3">{a.intended_class?.name || 'Not selected'}</td><td className="p-3">{a.guardian_name}<div className="text-xs text-slate-400">{a.guardian_phone}</div></td><td className="p-3 capitalize">{a.status.replace('_', ' ')}</td><td className="p-3 text-right"><Link className="text-blue-700 font-medium" href={`/admin/admissions/${a.id}`}>Open</Link></td></tr>) : <tr><td colSpan="6" className="p-8 text-center text-slate-400">No applications found.</td></tr>}
                </tbody></table></div>
                <Pagination links={admissions.links} />
            </div>
        </AdminLayout>
    </>
}
