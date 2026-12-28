import { Head, Link, router, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { useLearnerTerms } from '../../hooks/useLabels'
export default function AdmissionsShow({ admission }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const { data, setData, post, processing, errors } = useForm({ decision:'approve', notes:'' })
    const terminal = ['admitted','rejected','withdrawn'].includes(admission.status)
    const decide = e => { e.preventDefault(); post(`/admin/admissions/${admission.id}/decide`) }
    const confirm = (url, prompt) => { if (window.confirm(prompt)) router.post(url) }
    return <>
        <Head title={`Application ${admission.reference_number}`} /><AdminLayout title="Admission application">
            <div className="max-w-4xl space-y-5">
                <div className="page-header"><div><h2 className="page-title">{admission.full_name}</h2><p className="page-subtitle">{admission.reference_number}</p></div><Link href="/admin/admissions" className="btn-secondary">All applications</Link></div>
                <div className="card p-6 grid gap-5 sm:grid-cols-2">
                    <div><p className="text-xs uppercase text-slate-400">Status</p><p className="font-semibold capitalize">{admission.status.replace('_',' ')}</p></div>
                    <div><p className="text-xs uppercase text-slate-400">Intended class</p><p>{admission.intended_class?.name || 'Not selected'}</p></div>
                    <div><p className="text-xs uppercase text-slate-400">Date of birth / gender</p><p>{admission.date_of_birth} · {admission.gender}</p></div>
                    <div><p className="text-xs uppercase text-slate-400">Academic session</p><p>{admission.academic_session?.name || 'Not specified'}</p></div>
                    <div><p className="text-xs uppercase text-slate-400">Guardian</p><p>{admission.guardian_name}</p><p className="text-sm text-slate-500">{admission.guardian_phone}</p><p className="text-sm text-slate-500">{admission.guardian_email}</p></div>
                    <div><p className="text-xs uppercase text-slate-400">Previous school</p><p>{admission.previous_school || 'Not supplied'}</p></div>
                    {admission.address && <div className="sm:col-span-2"><p className="text-xs uppercase text-slate-400">Address</p><p>{admission.address}</p></div>}
                    {admission.review_notes && <div className="sm:col-span-2"><p className="text-xs uppercase text-slate-400">Review notes</p><p>{admission.review_notes}</p></div>}
                    {admission.student && <div className="sm:col-span-2"><p className="text-xs uppercase text-slate-400">{learnerLabel} record</p><Link className="text-blue-700" href={`/admin/students/${admission.student.id}`}>{admission.student.admission_number} · {admission.student.full_name}</Link></div>}
                </div>
                {!terminal && <section className="card p-6 space-y-4"><h3 className="font-semibold">Application decision</h3>
                    {admission.status === 'pending' && <button type="button" onClick={()=>confirm(`/admin/admissions/${admission.id}/review`,'Start reviewing this application?')} className="btn-secondary">Mark under review</button>}
                    <form onSubmit={decide} className="space-y-3"><label className="block text-sm">Decision<select value={data.decision} onChange={e=>setData('decision',e.target.value)} className="form-select mt-1 w-full"><option value="approve">Approve and create {learnerTerm}</option><option value="reject">Reject application</option></select></label><label className="block text-sm">Review notes<textarea value={data.notes} onChange={e=>setData('notes',e.target.value)} className="form-input mt-1 w-full" rows="3" /></label>{errors.notes && <p className="text-sm text-red-600">{errors.notes}</p>}{errors.general && <p className="text-sm text-red-600">{errors.general}</p>}<button disabled={processing} className="btn-primary">Save decision</button></form>
                    <button type="button" onClick={()=>confirm(`/admin/admissions/${admission.id}/withdraw`,'Withdraw this application?')} className="text-sm text-red-700">Withdraw application</button>
                </section>}
            </div>
        </AdminLayout>
    </>
}
