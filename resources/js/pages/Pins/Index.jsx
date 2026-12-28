import { Head, router, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { Link } from '@inertiajs/react'
import { useLearnerTerms } from '../../hooks/useLabels'

export default function PinsIndex({ sessions }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const { data, setData, post, processing } = useForm({ exam_session_id: '' })

    const submit = e => { e.preventDefault(); post('/admin/pins/generate') }

    return (
        <>
            <Head title="PIN Management" />
            <AdminLayout title="PIN Management">
                <div className="max-w-xl space-y-5">
                    <div className="page-header">
                        <h2 className="page-title">Report Card PINs</h2>
                    </div>

                    <form onSubmit={submit} className="card p-6 space-y-4">
                        <h3 className="font-semibold text-slate-800">Generate PINs for a Session</h3>
                        <p className="text-sm text-slate-500">
                            One PIN is generated per {learnerTerm}. {learnerLabels} use the PIN to view their report card online.
                        </p>
                        <div className="flex gap-3 items-end">
                            <div className="flex-1">
                                <label className="label">Exam session</label>
                                <select className="input" value={data.exam_session_id}
                                    onChange={e => setData('exam_session_id', e.target.value)}>
                                    <option value="">Select session…</option>
                                    {sessions.map(s => (
                                        <option key={s.id} value={s.id}>
                                            {s.name} — {s.class?.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <button type="submit" disabled={processing || !data.exam_session_id} className="btn-primary mb-0.5">
                                {processing ? 'Generating…' : 'Generate PINs'}
                            </button>
                        </div>
                    </form>

                    <div className="card p-6">
                        <h3 className="font-semibold text-slate-800 mb-3">Sessions with PINs</h3>
                        <div className="space-y-2">
                            {sessions.map(s => (
                                <div key={s.id} className="flex items-center justify-between px-3 py-2 bg-slate-50 rounded-lg">
                                    <div>
                                        <p className="text-sm font-medium text-slate-800">{s.name}</p>
                                        <p className="text-xs text-slate-500">{s.class?.name}</p>
                                    </div>
                                    <Link href={`/admin/pins/sessions/${s.id}`} className="btn-secondary text-xs py-1">
                                        Manage PINs
                                    </Link>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </AdminLayout>
        </>
    )
}
