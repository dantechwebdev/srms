import { Head, router, usePage } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'

/**
 * Learner report history: own published reports (current + historical),
 * placements, promotion, attendance and performance history, and a
 * photo update with preview. Server enforces ownership on every action.
 */
export default function StudentReports({ student, history, photo_approval_required }) {
    const { errors, flash } = usePage().props
    const [photo, setPhoto] = useState(null)
    const [photoPreview, setPhotoPreview] = useState(null)
    const term = student.learner_term ?? 'learner'
    const label = term.charAt(0).toUpperCase() + term.slice(1)

    const choosePhoto = file => {
        setPhoto(file)
        setPhotoPreview(file ? URL.createObjectURL(file) : null)
    }
    const submitPhoto = () => {
        if (!photo) return
        const data = new FormData()
        data.append('photo', photo)
        router.post('/portal/reports/photo', data, {
            forceFormData: true, preserveScroll: true,
            onSuccess: () => choosePhoto(null),
        })
    }

    return (
        <>
            <Head title="My Reports" />
            <AdminLayout title={`${label} Reports`}>
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <p className="eyebrow">{label} portal</p>
                            <h2 className="page-title">My Reports</h2>
                            <p className="page-subtitle">
                                {student.full_name} · {student.class}{student.stream ? ` ${student.stream}` : ''} —
                                current and historical published reports.
                            </p>
                        </div>
                        {student.photo_url && (
                            <img src={student.photo_url} alt="" className="h-16 w-16 rounded-full object-cover" />
                        )}
                    </div>

                    {flash?.success && <div role="status" className="px-4 py-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-800">{flash.success}</div>}
                    {Object.values(errors ?? {}).length > 0 && (
                        <div role="alert" className="px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">
                            {Object.values(errors).join(' ')}
                        </div>
                    )}

                    <section className="panel px-5 py-5">
                        <h3 className="panel-title">Published reports</h3>
                        <ul className="mt-3 space-y-3">
                            {history.reports.map(r => (
                                <li key={r.id} className="flex flex-wrap items-center gap-3 border-b border-slate-100 pb-3 text-sm">
                                    <div className="flex-1 min-w-48">
                                        <p className="font-medium">
                                            {r.academic_session} {r.term_name}
                                            {r.is_current && <span className="badge-green ml-2">Current</span>}
                                        </p>
                                        <p className="text-xs text-slate-500">
                                            {r.class}{r.stream ? ` ${r.stream}` : ''}
                                            {r.arm ? ` · Arm ${r.arm}` : ''}{r.inclination ? ` · ${r.inclination}` : ''}
                                            {r.mean_grade ? ` · Mean grade ${r.mean_grade}` : ''}
                                            {r.avg_score != null ? ` · Average ${r.avg_score}%` : ''}
                                            {r.position ? ` · Position ${r.position}` : ''}
                                            {r.promotion ? ` · ${r.promotion}` : ''}
                                        </p>
                                    </div>
                                    <a className="btn-secondary" target="_blank" rel="noreferrer"
                                        href={`/portal/reports/${r.id}`}>View</a>
                                    <a className="btn-primary" href={`/portal/reports/${r.id}/pdf`}>Download PDF</a>
                                </li>
                            ))}
                            {!history.reports.length && (
                                <li className="text-sm text-slate-500">No published reports yet.</li>
                            )}
                        </ul>
                    </section>

                    <div className="grid gap-4 lg:grid-cols-2">
                        <section className="panel px-5 py-5">
                            <h3 className="panel-title">Performance history</h3>
                            <ul className="mt-3 space-y-2 text-sm">
                                {history.performance_history.map((p, i) => (
                                    <li key={i} className="flex items-center gap-3">
                                        <span className="w-40 text-slate-500">{p.label}</span>
                                        <span className="flex-1 bg-slate-100 rounded h-3 overflow-hidden">
                                            <span className="block h-full bg-blue-600"
                                                style={{ width: `${Math.min(100, p.avg_score ?? 0)}%` }} />
                                        </span>
                                        <span className="font-medium">{p.avg_score ?? '—'}% {p.mean_grade ?? ''}</span>
                                    </li>
                                ))}
                                {!history.performance_history.length && <li className="text-slate-500">No history yet.</li>}
                            </ul>
                            <h3 className="panel-title mt-5">Attendance history</h3>
                            <ul className="mt-3 space-y-1 text-sm">
                                {history.attendance_history.map((a, i) => (
                                    <li key={i}>{a.academic_session} {a.term_name}: present {a.present},
                                        absent {a.absent} ({a.percentage}%)</li>
                                ))}
                                {!history.attendance_history.length && <li className="text-slate-500">No history yet.</li>}
                            </ul>
                        </section>

                        <section className="panel px-5 py-5">
                            <h3 className="panel-title">Placements & promotion</h3>
                            <ul className="mt-3 space-y-1 text-sm">
                                {history.placements.map((p, i) => (
                                    <li key={i}>{p.academic_session}: {p.class}{p.stream ? ` ${p.stream}` : ''}
                                        {p.status ? ` (${p.status})` : ''}</li>
                                ))}
                                {!history.placements.length && <li className="text-slate-500">No placement records.</li>}
                            </ul>
                            <ul className="mt-3 space-y-1 text-sm">
                                {history.promotions.map((p, i) => (
                                    <li key={i}>Promotion: {p.from_class} → {p.to_class}
                                        {p.decision ? ` (${p.decision})` : ''}</li>
                                ))}
                            </ul>

                            <h3 className="panel-title mt-5">Update photo</h3>
                            <p className="panel-sub">
                                JPG, PNG or WebP, up to 2 MB.
                                {photo_approval_required
                                    ? ' An administrator approves new photos before they appear.'
                                    : ' Your new photo applies immediately.'}
                                {' '}Already-issued reports keep their original photo.
                            </p>
                            <div className="mt-3 flex flex-wrap items-center gap-3">
                                {photoPreview && (
                                    <img src={photoPreview} alt="New photo preview"
                                        className="h-20 w-20 rounded-lg object-cover border" />
                                )}
                                <input type="file" accept="image/jpeg,image/png,image/webp"
                                    aria-label="Choose new photo"
                                    onChange={e => choosePhoto(e.target.files?.[0] ?? null)} />
                                <button className="btn-primary" disabled={!photo} onClick={submitPhoto}>
                                    Submit photo
                                </button>
                            </div>
                        </section>
                    </div>
                </div>
            </AdminLayout>
        </>
    )
}
