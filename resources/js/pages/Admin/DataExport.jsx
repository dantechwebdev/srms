import { Head, useForm } from '@inertiajs/react'
import AdminLayout from '../../components/layout/AdminLayout'
import { EmptyState } from '../../components/ui'
import { useLearnerTerms } from '../../hooks/useLabels'

export default function DataExport({ files }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const { post, processing, errors } = useForm({})

    const generate = (e) => { e.preventDefault(); post('/admin/data-export') }

    return (
        <>
            <Head title="Data Export" />
            <AdminLayout title="Data Export">
                <div className="space-y-6 max-w-3xl">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Data Export</h2>
                            <p className="page-subtitle">Your module's data belongs to you. Export a complete copy of your module at any time.</p>
                        </div>
                    </div>

                    <div className="card p-5 text-sm text-slate-600 space-y-2">
                        <p>
                            This generates a ZIP file containing every {learnerTerm}, teacher, guardian, class, academic record,
                            result, report card, fee, and document stored for your module — in plain, structured JSON
                            plus the original uploaded files. Other modules' records are never included. Nothing here
                            is locked to this software: you can take it anywhere.
                        </p>
                        <p>
                            This works even if your service is temporarily suspended. Your data is never deleted when a
                            subscription lapses.
                        </p>
                    </div>

                    <form onSubmit={generate} className="card p-5 flex items-center justify-between">
                        <p className="text-sm text-slate-600">Generating a full export may take a moment for larger schools.</p>
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? 'Generating…' : 'Generate New Export'}
                        </button>
                    </form>
                    {errors.general && (
                        <div role="alert" className="px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">{errors.general}</div>
                    )}

                    <div className="card overflow-hidden">
                        <div className="px-5 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-sm text-slate-800">Previous Exports</div>
                        {files.length === 0 ? (
                            <EmptyState title="No exports yet" description="Generate your first export above." />
                        ) : (
                            <table className="table">
                                <thead><tr><th>File</th><th>Size</th><th>Generated</th><th /></tr></thead>
                                <tbody>
                                    {files.map(f => (
                                        <tr key={f.name}>
                                            <td className="font-mono text-xs">{f.name}</td>
                                            <td className="text-sm text-slate-500">{f.size_mb} MB</td>
                                            <td className="text-sm text-slate-500">{new Date(f.created_at).toLocaleString('en-NG')}</td>
                                            <td className="text-right">
                                                <a href={`/admin/data-export/${f.name}/download`} className="btn-secondary text-sm">Download</a>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>
                </div>
            </AdminLayout>
        </>
    )
}
