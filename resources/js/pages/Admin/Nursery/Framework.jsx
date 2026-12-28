import { Head, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../../components/layout/AdminLayout'

const PROGRESS_LABEL = { emerging: 'Emerging', developing: 'Developing', secure: 'Secure' }
const STATUS_BADGE = { draft: 'badge-blue', reviewed: 'badge-gold', published: 'badge-green' }
const STATUS_LABEL = { draft: 'Draft — awaiting review', reviewed: 'Reviewed — ready to publish', published: 'Published to pupil portal' }

export default function NurseryFramework({ areas = [], term_summaries = [] }) {
    const areaForm = useForm({ name: '' })
    const [renamingId, setRenamingId] = useState(null)
    const [renameValue, setRenameValue] = useState('')
    const [milestoneDrafts, setMilestoneDrafts] = useState({})
    const [editingMilestoneId, setEditingMilestoneId] = useState(null)
    const [milestoneValue, setMilestoneValue] = useState('')
    const [openSummaryId, setOpenSummaryId] = useState(null)

    const addArea = (event) => {
        event.preventDefault()
        areaForm.post('/admin/nursery-framework/areas', { preserveScroll: true, onSuccess: () => areaForm.reset() })
    }
    const saveRename = (area) => {
        router.put(`/admin/nursery-framework/areas/${area.id}`, { name: renameValue }, {
            preserveScroll: true, onSuccess: () => setRenamingId(null),
        })
    }
    const toggleArea = (area) => router.put(`/admin/nursery-framework/areas/${area.id}`,
        { is_active: !area.is_active }, { preserveScroll: true })

    const addMilestone = (area) => {
        const statement = (milestoneDrafts[area.id] ?? '').trim()
        if (!statement) return
        router.post('/admin/nursery-framework/milestones',
            { learning_area_id: area.id, statement },
            { preserveScroll: true, onSuccess: () => setMilestoneDrafts(d => ({ ...d, [area.id]: '' })) })
    }
    const saveMilestone = (milestone) => {
        router.put(`/admin/nursery-framework/milestones/${milestone.id}`, { statement: milestoneValue }, {
            preserveScroll: true, onSuccess: () => setEditingMilestoneId(null),
        })
    }
    const toggleMilestone = (milestone) => router.put(`/admin/nursery-framework/milestones/${milestone.id}`,
        { is_active: !milestone.is_active }, { preserveScroll: true })
    const deleteMilestone = (milestone) => {
        if (window.confirm('Delete this milestone? If pupils already have progress recorded, it will be deactivated instead.')) {
            router.delete(`/admin/nursery-framework/milestones/${milestone.id}`, { preserveScroll: true })
        }
    }
    const summaryAction = (summary, action) =>
        router.post(`/admin/nursery-framework/term-summaries/${summary.id}/${action}`, {}, { preserveScroll: true })

    return (
        <>
            <Head title="Nursery Framework" />
            <AdminLayout title="Nursery Framework">
                <div className="mx-auto max-w-5xl space-y-5">
                    <div>
                        <p className="eyebrow">Nursery module</p>
                        <h1 className="text-xl font-semibold text-slate-900">Developmental framework</h1>
                        <p className="mt-1 max-w-2xl text-sm text-slate-500">
                            Learning areas and milestones for Nursery pupils. Class teachers tag observations
                            to an area and mark milestone progress each term; compiled term summaries are
                            reviewed here before they appear in the pupil portal.
                        </p>
                    </div>

                    <section className="panel px-4 py-4 sm:px-5">
                        <h2 className="panel-title">Term summaries for review</h2>
                        <p className="mt-1 text-xs text-slate-500">Compiled by class teachers. Pupils see a summary only after review and publication.</p>
                        {!term_summaries.length ? (
                            <p className="mt-3 text-sm text-slate-500">No term summaries compiled yet.</p>
                        ) : (
                            <div className="mt-3 space-y-3">
                                {term_summaries.map(summary => (
                                    <article key={summary.id} className="rounded-xl border border-slate-200 p-3 sm:p-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div>
                                                <p className="font-medium text-slate-900">
                                                    {summary.student?.first_name} {summary.student?.last_name}
                                                    <span className="ml-2 text-xs font-normal text-slate-500">{summary.class?.name}</span>
                                                </p>
                                                <p className="text-xs text-slate-500">
                                                    {summary.term?.academic_session?.name} · {summary.term?.name} · compiled by {summary.teacher?.first_name} {summary.teacher?.last_name}
                                                </p>
                                            </div>
                                            <span className={STATUS_BADGE[summary.status]}>{STATUS_LABEL[summary.status]}</span>
                                        </div>
                                        <p className="mt-2 text-xs text-slate-500">
                                            {summary.snapshot?.observation_count ?? 0} published observation(s) · {summary.snapshot?.milestone_count ?? 0} milestone mark(s)
                                        </p>
                                        {summary.teacher_comment && (
                                            <p className="mt-2 whitespace-pre-wrap text-sm text-slate-700"><strong>Teacher comment:</strong> {summary.teacher_comment}</p>
                                        )}
                                        <div className="mt-3 flex flex-wrap gap-2">
                                            <button type="button" className="btn-secondary btn-sm"
                                                onClick={() => setOpenSummaryId(openSummaryId === summary.id ? null : summary.id)}>
                                                {openSummaryId === summary.id ? 'Hide compiled summary' : 'Preview compiled summary'}
                                            </button>
                                            {summary.status === 'draft' && (
                                                <button type="button" className="btn-primary btn-sm" onClick={() => summaryAction(summary, 'review')}>Mark reviewed</button>
                                            )}
                                            {summary.status === 'reviewed' && (
                                                <button type="button" className="btn-primary btn-sm" onClick={() => summaryAction(summary, 'publish')}>Publish to pupil portal</button>
                                            )}
                                            {summary.status !== 'draft' && (
                                                <button type="button" className="btn-secondary btn-sm" onClick={() => summaryAction(summary, 'return')}>
                                                    {summary.status === 'published' ? 'Unpublish / return to draft' : 'Return to draft'}
                                                </button>
                                            )}
                                        </div>
                                        {openSummaryId === summary.id && (
                                            <div className="mt-3 space-y-3 rounded-lg bg-slate-50 p-3">
                                                {!(summary.snapshot?.areas ?? []).length && <p className="text-sm text-slate-500">Nothing compiled yet for this term.</p>}
                                                {(summary.snapshot?.areas ?? []).map(area => (
                                                    <div key={area.name}>
                                                        <p className="text-sm font-semibold text-slate-800">{area.name}</p>
                                                        {area.observations.map((obs, i) => (
                                                            <p key={i} className="mt-1 text-sm text-slate-700">{obs.summary} <span className="text-xs text-slate-400">({obs.observed_on})</span></p>
                                                        ))}
                                                        {area.milestones.map((m, i) => (
                                                            <p key={i} className="mt-1 text-sm text-slate-700">
                                                                {m.statement} — <span className="font-medium">{PROGRESS_LABEL[m.progress] ?? m.progress}</span>
                                                            </p>
                                                        ))}
                                                    </div>
                                                ))}
                                            </div>
                                        )}
                                    </article>
                                ))}
                            </div>
                        )}
                    </section>

                    <section className="panel space-y-4 px-4 py-4 sm:px-5">
                        <div>
                            <h2 className="panel-title">Learning areas &amp; milestones</h2>
                            <p className="mt-1 text-xs text-slate-500">Deactivating an area or milestone hides it from new teacher entries; existing pupil records are kept.</p>
                        </div>

                        {areas.map(area => (
                            <article key={area.id} className="rounded-xl border border-slate-200 p-3 sm:p-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    {renamingId === area.id ? (
                                        <span className="flex flex-wrap items-center gap-2">
                                            <input value={renameValue} onChange={e => setRenameValue(e.target.value)} className="input" maxLength={120} aria-label="Learning area name" />
                                            <button type="button" className="btn-primary btn-sm" onClick={() => saveRename(area)}>Save</button>
                                            <button type="button" className="btn-secondary btn-sm" onClick={() => setRenamingId(null)}>Cancel</button>
                                        </span>
                                    ) : (
                                        <p className="font-medium text-slate-900">
                                            {area.name}
                                            {!area.is_active && <span className="badge-gray ml-2">Inactive</span>}
                                            <span className="ml-2 text-xs font-normal text-slate-500">{area.observations_count ?? 0} tagged observation(s)</span>
                                        </p>
                                    )}
                                    <span className="flex gap-2">
                                        <button type="button" className="btn-secondary btn-sm"
                                            onClick={() => { setRenamingId(area.id); setRenameValue(area.name) }}>Rename</button>
                                        <button type="button" className="btn-secondary btn-sm" onClick={() => toggleArea(area)}>
                                            {area.is_active ? 'Deactivate' : 'Reactivate'}
                                        </button>
                                    </span>
                                </div>

                                <ul className="mt-3 space-y-2">
                                    {(area.milestones ?? []).map(milestone => (
                                        <li key={milestone.id} className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2">
                                            {editingMilestoneId === milestone.id ? (
                                                <span className="flex flex-1 flex-wrap items-center gap-2">
                                                    <input value={milestoneValue} onChange={e => setMilestoneValue(e.target.value)} className="input flex-1" maxLength={500} aria-label="Milestone statement" />
                                                    <button type="button" className="btn-primary btn-sm" onClick={() => saveMilestone(milestone)}>Save</button>
                                                    <button type="button" className="btn-secondary btn-sm" onClick={() => setEditingMilestoneId(null)}>Cancel</button>
                                                </span>
                                            ) : (
                                                <>
                                                    <span className="text-sm text-slate-700">
                                                        {milestone.statement}
                                                        {!milestone.is_active && <span className="badge-gray ml-2">Inactive</span>}
                                                        {(milestone.progress_records_count ?? 0) > 0 && (
                                                            <span className="ml-2 text-xs text-slate-500">{milestone.progress_records_count} pupil mark(s)</span>
                                                        )}
                                                    </span>
                                                    <span className="flex gap-2">
                                                        <button type="button" className="btn-secondary btn-sm"
                                                            onClick={() => { setEditingMilestoneId(milestone.id); setMilestoneValue(milestone.statement) }}>Edit</button>
                                                        <button type="button" className="btn-secondary btn-sm" onClick={() => toggleMilestone(milestone)}>
                                                            {milestone.is_active ? 'Deactivate' : 'Reactivate'}
                                                        </button>
                                                        <button type="button" className="btn-secondary btn-sm" onClick={() => deleteMilestone(milestone)}>Delete</button>
                                                    </span>
                                                </>
                                            )}
                                        </li>
                                    ))}
                                    {!(area.milestones ?? []).length && <li className="text-sm text-slate-500">No milestones yet for this area.</li>}
                                </ul>

                                <div className="mt-3 flex flex-wrap gap-2">
                                    <input
                                        value={milestoneDrafts[area.id] ?? ''}
                                        onChange={e => setMilestoneDrafts(d => ({ ...d, [area.id]: e.target.value }))}
                                        placeholder="New milestone, e.g. Counts objects to 10"
                                        className="input flex-1" maxLength={500}
                                        aria-label={`New milestone for ${area.name}`}
                                    />
                                    <button type="button" className="btn-secondary" onClick={() => addMilestone(area)}>Add milestone</button>
                                </div>
                            </article>
                        ))}

                        <form onSubmit={addArea} className="flex flex-wrap items-end gap-2">
                            <label className="block flex-1 text-sm font-medium text-slate-700">New learning area
                                <input value={areaForm.data.name} onChange={e => areaForm.setData('name', e.target.value)}
                                    className="input mt-1 w-full" maxLength={120} required placeholder="e.g. Outdoor Learning" />
                                {areaForm.errors.name && <span className="mt-1 block text-xs text-red-600">{areaForm.errors.name}</span>}
                            </label>
                            <button type="submit" disabled={areaForm.processing} className="btn-primary">Add area</button>
                        </form>
                    </section>
                </div>
            </AdminLayout>
        </>
    )
}
