import { Link, router } from '@inertiajs/react'
import ResultEntryForm from '../../../components/results/ResultEntryForm'
import { ProgressBar } from '../../../components/dashboard/MetricSections'
import { useLearnerTerms } from '../../../hooks/useLabels'

export default function TeacherEntrySheet(props) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const { progress, submission, submit_url, session, subject, streamId } = props
    const status = session?.is_published ? 'published' : (submission?.status ?? 'draft')

    const header = (
                <section className="card p-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 className="font-semibold text-slate-800">
                                {subject?.name} — single score per {learnerTerm} (max {subject?.max_mark}, pass {subject?.pass_mark})
                            </h3>
                            <p className="text-xs text-slate-500 mt-1">
                                No separate CA/exam split in this system. Saving keeps a draft you can
                                resume; submitting locks these marks until your Level Admin returns them.
                                {' '}Status: <span className="capitalize font-medium">{status}</span>
                                {submission?.return_reason ? ` · Returned: ${submission.return_reason}` : ''}
                            </p>
                        </div>
                        {!session?.is_published && status !== 'submitted' && (
                            <button type="button" className="btn-primary text-sm"
                                disabled={!progress || progress.missing > 0}
                                title={progress?.missing > 0 ? `${progress.missing} mark(s) still missing` : 'Submit for review'}
                                onClick={() => router.post(submit_url, {
                                    exam_session_id: session.id,
                                    subject_id: subject.id,
                                    stream_id: streamId,
                                }, { preserveScroll: true })}>
                                Submit marks
                            </button>
                        )}
                    </div>
                    {progress && (
                        <div className="mt-3">
                            <ProgressBar percent={progress.percent_complete}
                                label={`${progress.entered}/${progress.expected} entered · ${progress.missing} missing · ${progress.absent} absent${progress.average_pct !== null ? ` · average ${progress.average_pct}%` : ''}`} />
                            {progress.missing_students?.length > 0 && (
                                <p className="text-xs text-amber-700 mt-1">
                                    Missing marks: {progress.missing_students.map(m => m.name).join(', ')}
                                </p>
                            )}
                        </div>
                    )}
                    <Link href="/teacher/results" className="text-xs text-blue-700 hover:underline mt-2 inline-block">← All my subjects</Link>
                </section>
    )

    return <ResultEntryForm {...props} header={header} locked={status === 'submitted'} />
}
