import { Head, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { useLearnerTerms } from '../../hooks/useLabels'

export default function TransfersIndex({ students = [], classes = [], transfers = [] }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const incoming = useForm({ student_id:'', other_school_name:'', transfer_date:new Date().toISOString().slice(0,10), reason:'', class_id:'' })
    const outgoing = useForm({ student_id:'', other_school_name:'', transfer_date:new Date().toISOString().slice(0,10), reason:'' })
    const submitIncoming = e => { e.preventDefault(); incoming.post('/admin/transfers/incoming') }
    const submitOutgoing = e => { e.preventDefault(); outgoing.post('/admin/transfers/outgoing') }
    const studentLabel = s => `${s.admission_number} · ${s.first_name} ${s.last_name}`
    return <>
        <Head title={`${learnerLabel} transfers`} /><AdminLayout title={`${learnerLabel} transfers`}>
            <div className="space-y-5">
                <div><h2 className="page-title">{learnerLabel} transfers</h2><p className="page-subtitle">Record transfers separately from academic promotions.</p></div>
                <div className="grid gap-5 xl:grid-cols-2">
                    <form onSubmit={submitIncoming} className="card p-6 space-y-3"><h3 className="font-semibold">Incoming transfer</h3><p className="text-sm text-slate-500">Create the {learnerTerm} record first, then record their previous school here.</p>
                        <label className="block text-sm">{learnerLabel}<select required value={incoming.data.student_id} onChange={e=>incoming.setData('student_id',e.target.value)} className="form-select mt-1 w-full"><option value="">Choose {learnerTerm}</option>{students.map(s=><option key={s.id} value={s.id}>{studentLabel(s)}</option>)}</select>{incoming.errors.student_id && <span className="text-red-600">{incoming.errors.student_id}</span>}</label>
                        <label className="block text-sm">Previous school<input required value={incoming.data.other_school_name} onChange={e=>incoming.setData('other_school_name',e.target.value)} className="form-input mt-1 w-full" /></label>
                        <label className="block text-sm">Transfer date<input type="date" required value={incoming.data.transfer_date} onChange={e=>incoming.setData('transfer_date',e.target.value)} className="form-input mt-1 w-full" /></label>
                        <label className="block text-sm">Assign class<select value={incoming.data.class_id} onChange={e=>incoming.setData('class_id',e.target.value)} className="form-select mt-1 w-full"><option value="">Keep current class</option>{classes.map(c=><option key={c.id} value={c.id}>{c.name}</option>)}</select></label>
                        <label className="block text-sm">Reason<textarea value={incoming.data.reason} onChange={e=>incoming.setData('reason',e.target.value)} className="form-input mt-1 w-full" rows="2" /></label>
                        {incoming.errors.general && <p className="text-sm text-red-600">{incoming.errors.general}</p>}<button disabled={incoming.processing} className="btn-primary">Record incoming transfer</button>
                    </form>
                    <form onSubmit={submitOutgoing} className="card p-6 space-y-3"><h3 className="font-semibold">Outgoing transfer</h3><p className="text-sm text-slate-500">The {learnerTerm} will be marked as transferred out once saved.</p>
                        <label className="block text-sm">{learnerLabel}<select required value={outgoing.data.student_id} onChange={e=>outgoing.setData('student_id',e.target.value)} className="form-select mt-1 w-full"><option value="">Choose {learnerTerm}</option>{students.map(s=><option key={s.id} value={s.id}>{studentLabel(s)}</option>)}</select>{outgoing.errors.student_id && <span className="text-red-600">{outgoing.errors.student_id}</span>}</label>
                        <label className="block text-sm">Destination school<input required value={outgoing.data.other_school_name} onChange={e=>outgoing.setData('other_school_name',e.target.value)} className="form-input mt-1 w-full" /></label>
                        <label className="block text-sm">Transfer date<input type="date" required value={outgoing.data.transfer_date} onChange={e=>outgoing.setData('transfer_date',e.target.value)} className="form-input mt-1 w-full" /></label>
                        <label className="block text-sm">Reason<textarea value={outgoing.data.reason} onChange={e=>outgoing.setData('reason',e.target.value)} className="form-input mt-1 w-full" rows="2" /></label>
                        {outgoing.errors.general && <p className="text-sm text-red-600">{outgoing.errors.general}</p>}<button disabled={outgoing.processing} className="btn-primary">Record outgoing transfer</button>
                    </form>
                </div>
                <div className="card overflow-hidden"><div className="p-4 border-b border-slate-100"><h3 className="font-semibold">Transfer history</h3></div><div className="overflow-x-auto"><table className="w-full text-sm"><thead className="bg-slate-50 text-slate-500"><tr><th className="p-3 text-left">Date</th><th className="p-3 text-left">{learnerLabel}</th><th className="p-3 text-left">Direction</th><th className="p-3 text-left">Other school</th><th className="p-3 text-left">Class</th></tr></thead><tbody className="divide-y divide-slate-100">{transfers.length ? transfers.map(t=><tr key={t.id}><td className="p-3">{t.transfer_date}</td><td className="p-3">{t.student?.full_name || learnerLabel}</td><td className="p-3 capitalize">{t.direction}</td><td className="p-3">{t.other_school_name}</td><td className="p-3">{t.class?.name || '—'}</td></tr>) : <tr><td colSpan="5" className="p-8 text-center text-slate-400">No transfers recorded yet.</td></tr>}</tbody></table></div></div>
            </div>
        </AdminLayout>
    </>
}
