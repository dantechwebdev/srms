import { Head, Link, useForm } from '@inertiajs/react'
import AdminLayout from '../layout/AdminLayout'
import { useLearnerTerms } from '../../hooks/useLabels'

/**
 * Score-entry sheet shared by the admin and teacher screens. URLs come from
 * the server (`urls.save`, `urls.back`) — see AttendanceRegister for why.
 */
export default function ResultEntryForm({ session, subject, students, existing, streamId, urls, header, locked: lockedProp = false, components = [], component_scores = {}, rating_options = [], remark_suggestions = [] }) {
    // Keyboard-friendly gradebook: Enter / ArrowDown moves to the same
    // column in the next row, ArrowUp to the previous row.
    const gradebookKeys = e => {
        if (!['Enter', 'ArrowDown', 'ArrowUp'].includes(e.key)) return
        const cell = e.target.closest?.('[data-gradebook-col]')
        if (!cell) return
        e.preventDefault()
        const col = cell.dataset.gradebookCol
        const cells = [...e.currentTarget.querySelectorAll(`[data-gradebook-col="${col}"]:not([disabled])`)]
        const next = cells[cells.indexOf(cell) + (e.key === 'ArrowUp' ? -1 : 1)]
        if (next) { next.focus(); next.select?.() }
    }
    const overMax = (value, max) => value !== '' && value !== null && Number(value) > Number(max)
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const initEntries = () => Object.fromEntries(
        students.map(s => [s.id, {
            score:     existing[s.id]?.score ?? '',
            ca_score:  existing[s.id]?.ca_score ?? '',
            exam_score: existing[s.id]?.exam_score ?? '',
            is_absent: existing[s.id]?.is_absent ?? false,
            score_state: existing[s.id]?.score_state ?? (existing[s.id]?.is_absent ? 'absent' : 'scored'),
            remarks:   existing[s.id]?.remarks ?? '',
            components: Object.fromEntries(components.map(c => [c.id, {
                score: component_scores[s.id]?.[c.id]?.score ?? '',
                rating: component_scores[s.id]?.[c.id]?.rating ?? '',
            }])),
        }])
    )

    const { data, setData, post, processing, errors } = useForm({
        exam_session_id: session.id,
        class_id:        session.class_id,
        stream_id:       streamId ?? null,
        subject_id:      subject.id,
        entries:         initEntries(),
    })

    const setEntry = (studentId, field, value) => {
        const entry = { ...data.entries[studentId], [field]: value }
        // CA/exam split: entering either component makes the total their
        // sum (the server derives and verifies it the same way). Clearing
        // both returns to single-total entry.
        if (field === 'ca_score' || field === 'exam_score') {
            const hasComponent = entry.ca_score !== '' || entry.exam_score !== ''
            entry.score = hasComponent
                ? String((Number(entry.ca_score) || 0) + (Number(entry.exam_score) || 0))
                : ''
        }
        if (field === 'is_absent') {
            entry.score_state = value ? 'absent' : 'scored'
            if (value) { entry.score = ''; entry.ca_score = ''; entry.exam_score = '' }
        }
        if (field === 'score_state') {
            entry.is_absent = value === 'absent'
            if (value !== 'scored') { entry.score = ''; entry.ca_score = ''; entry.exam_score = '' }
        }
        setData('entries', { ...data.entries, [studentId]: entry })
    }

    // Component entry: total is the sum of configured components
    // (server derives and enforces each maximum the same way).
    const setComponent = (studentId, componentId, field, value) => {
        const entry = { ...data.entries[studentId] }
        entry.components = { ...entry.components, [componentId]: { ...entry.components[componentId], [field]: value } }
        const filled = Object.values(entry.components).filter(c => c.score !== '' && c.score !== null)
        entry.score = filled.length ? String(filled.reduce((sum, c) => sum + (Number(c.score) || 0), 0)) : ''
        entry.ca_score = ''
        entry.exam_score = ''
        setData('entries', { ...data.entries, [studentId]: entry })
    }

    const submit = e => { e.preventDefault(); post(urls.save) }

    const passingCount = Object.values(data.entries).filter(e =>
        !e.is_absent && e.score !== '' && Number(e.score) >= subject.pass_mark
    ).length

    const locked = session.is_published || lockedProp

    return (
        <>
            <Head title={`Results — ${subject.name}`} />
            <AdminLayout title="Results Entry">
                <div className="space-y-5">
                    {header}
                <form onSubmit={submit} className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">{subject.name}</h2>
                            <p className="page-subtitle">{session.name} · Max: {subject.max_mark} · Pass: {subject.pass_mark} · {components.length
                            ? `Enter each component (maxima shown); the total is their sum.`
                            : 'Enter a single total, or CA + exam and the total is their sum.'}</p>
                        </div>
                        <div className="flex gap-3">
                            <Link href={urls.back} className="btn-secondary">← Back</Link>
                            <button type="submit" disabled={processing || locked} className="btn-primary">
                                {processing ? 'Saving…' : 'Save Results'}
                            </button>
                        </div>
                    </div>

                    {locked && (
                        <div role="status" className="px-4 py-3 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800">
                            These results are published and can no longer be edited.
                        </div>
                    )}
                    {errors.general && (
                        <div role="alert" className="px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">{errors.general}</div>
                    )}

                    <div className="card overflow-hidden">
                        <div className="flex items-center justify-between px-5 py-3 bg-slate-50 border-b border-slate-200">
                            <span className="text-sm text-slate-600">{students.length} {learnerTerms}</span>
                            <span className="text-sm text-green-700 font-medium">{passingCount} passing</span>
                        </div>

                        <div className="overflow-x-auto">
                            <table className="table" onKeyDown={gradebookKeys}>
                                <thead>
                                    <tr>
                                        <th className="w-8">#</th>
                                        <th>{learnerLabel}</th>
                                        {components.length ? components.map(c => (
                                            <th key={c.id} className="w-32 text-center">{c.name} <span className="font-normal text-slate-400">/ {c.max_score}</span></th>
                                        )) : (<>
                                            <th className="w-28 text-center">CA <span className="font-normal text-slate-400">(optional)</span></th>
                                            <th className="w-28 text-center">Exam <span className="font-normal text-slate-400">(optional)</span></th>
                                        </>)}
                                        <th className="w-32 text-center">Total / {subject.max_mark}</th>
                                        <th className="w-36 text-center">Score state</th>
                                        <th>Remarks</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {students.map((student, idx) => {
                                        const entry  = data.entries[student.id] ?? {}
                                        const score  = Number(entry.score)
                                        const passed = !entry.is_absent && entry.score !== '' && score >= subject.pass_mark
                                        const failed = !entry.is_absent && entry.score !== '' && score < subject.pass_mark

                                        return (
                                            <tr key={student.id} className={entry.is_absent ? 'opacity-40' : ''}>
                                                <td className="text-slate-400 text-xs">{idx + 1}</td>
                                                <td>
                                                    <p className="font-medium text-slate-800">{student.full_name}</p>
                                                    <p className="text-xs text-slate-400 font-mono">{student.admission_number}</p>
                                                </td>
                                                {components.length ? components.map(c => (
                                                    <td key={c.id} className="text-center">
                                                        <input type="number" inputMode="decimal" data-gradebook-col={`component-${c.id}`} min={0} max={c.max_score} step="0.5"
                                                            aria-label={`${c.name} score for ${student.full_name}`}
                                                            aria-invalid={overMax(entry.components?.[c.id]?.score, c.max_score)}
                                                            disabled={entry.is_absent || (entry.score_state && entry.score_state !== 'scored') || locked}
                                                            value={entry.components?.[c.id]?.score ?? ''}
                                                            onChange={e => setComponent(student.id, c.id, 'score', e.target.value)}
                                                            className="input min-h-11 w-20 text-center font-mono" />
                                                        {!!rating_options.length && (
                                                            <select aria-label={`${c.name} rating for ${student.full_name}`}
                                                                disabled={entry.is_absent || (entry.score_state && entry.score_state !== 'scored') || locked}
                                                                value={entry.components?.[c.id]?.rating ?? ''}
                                                                onChange={e => setComponent(student.id, c.id, 'rating', e.target.value)}
                                                                className="input mt-1 min-h-11 w-24 text-xs">
                                                                <option value="">Rating</option>
                                                                {rating_options.map(r => <option key={r.code} value={r.code}>{r.label}</option>)}
                                                            </select>
                                                        )}
                                                        {errors[`entries.${student.id}.components.${c.id}.score`] && (
                                                            <span className="mt-1 block text-xs text-red-600" role="alert">{errors[`entries.${student.id}.components.${c.id}.score`]}</span>
                                                        )}
                                                    </td>
                                                )) : (<>
                                                <td className="text-center">
                                                    <input type="number" inputMode="decimal" data-gradebook-col="ca" min={0} max={subject.max_mark} step="0.5"
                                                        aria-label={`CA score for ${student.full_name}`}
                                                        disabled={entry.is_absent || (entry.score_state && entry.score_state !== 'scored') || locked}
                                                        value={entry.ca_score ?? ''}
                                                        onChange={e => setEntry(student.id, 'ca_score', e.target.value)}
                                                        className="input w-20 text-center font-mono" />
                                                    {errors[`entries.${student.id}.ca_score`] && (
                                                        <span className="mt-1 block text-xs text-red-600" role="alert">{errors[`entries.${student.id}.ca_score`]}</span>
                                                    )}
                                                </td>
                                                <td className="text-center">
                                                    <input type="number" inputMode="decimal" data-gradebook-col="exam" min={0} max={subject.max_mark} step="0.5"
                                                        aria-label={`Exam score for ${student.full_name}`}
                                                        disabled={entry.is_absent || (entry.score_state && entry.score_state !== 'scored') || locked}
                                                        value={entry.exam_score ?? ''}
                                                        onChange={e => setEntry(student.id, 'exam_score', e.target.value)}
                                                        className="input w-20 text-center font-mono" />
                                                </td>
                                                </>)}
                                                <td className="text-center">
                                                    <input type="number" inputMode="decimal" data-gradebook-col="total" min={0} max={subject.max_mark} step="0.5"
                                                        aria-label={`Total score for ${student.full_name}`}
                                                        aria-invalid={overMax(entry.score, subject.max_mark)}
                                                        disabled={entry.is_absent || locked || entry.ca_score !== '' || entry.exam_score !== '' || (components.length > 0 && Object.values(entry.components ?? {}).some(c => c.score !== ''))}
                                                        title={entry.ca_score !== '' || entry.exam_score !== '' ? 'Total is CA + exam' : undefined}
                                                        value={entry.score ?? ''}
                                                        onChange={e => setEntry(student.id, 'score', e.target.value)}
                                                        className={`input w-24 text-center font-mono ${passed ? 'border-green-300 bg-green-50' : ''} ${failed ? 'border-red-300 bg-red-50' : ''}`} />
                                                    {overMax(entry.score, subject.max_mark) && (
                                                        <span className="mt-1 block text-xs text-red-600" role="alert">Above max {subject.max_mark}</span>
                                                    )}
                                                    {errors[`entries.${student.id}.score`] && (
                                                        <span className="mt-1 block text-xs text-red-600" role="alert">{errors[`entries.${student.id}.score`]}</span>
                                                    )}
                                                </td>
                                                <td className="text-center">
                                                    <select disabled={locked}
                                                        aria-label={`Score state for ${student.full_name}`}
                                                        value={entry.score_state ?? 'scored'}
                                                        onChange={e => setEntry(student.id, 'score_state', e.target.value)}
                                                        className="input min-h-11 w-32 text-xs">
                                                        <option value="scored">Scored (0 is a real zero)</option>
                                                        <option value="absent">Absent</option>
                                                        <option value="exempt">Exempt</option>
                                                        <option value="not_applicable">Not applicable</option>
                                                        <option value="missing">Missing</option>
                                                    </select>
                                                </td>
                                                <td>
                                                    <input type="text" className="input text-xs" disabled={locked}
                                                        aria-label={`Subject remark for ${student.full_name}`}
                                                        list="subject-remark-suggestions"
                                                        value={entry.remarks ?? ''}
                                                        onChange={e => setEntry(student.id, 'remarks', e.target.value)}
                                                        placeholder="Subject remark" />
                                                </td>
                                            </tr>
                                        )
                                    })}
                                </tbody>
                            </table>
                            <datalist id="subject-remark-suggestions">
                                {remark_suggestions.map(s => <option key={s.id} value={s.text} />)}
                            </datalist>
                            <p className="px-5 py-2 text-xs text-slate-400">Enter or ↓ moves to the next learner in the same column. Drafts save and can be resumed.</p>
                        </div>

                        <div className="flex justify-end px-5 py-4 border-t border-slate-100 bg-slate-50">
                            <button type="submit" disabled={processing || locked} className="btn-primary">
                                {processing ? 'Saving…' : 'Save Results'}
                            </button>
                        </div>
                    </div>
                </form>
                </div>
            </AdminLayout>
        </>
    )
}
