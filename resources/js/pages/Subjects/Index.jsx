import { Head, Link, router } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { EmptyState, ConfirmModal } from '../../components/ui'

const CATEGORY_BADGE = {
    core:       'badge-blue',
    sciences:   'badge-green',
    humanities: 'badge-purple',
    languages:  'badge-orange',
    technical:  'badge-gray',
    arts:       'badge-gray',
    sports:     'badge-gray',
    other:      'badge-gray',
}

const CATEGORIES = [
    { value: 'core',       label: 'Core / Compulsory' },
    { value: 'sciences',   label: 'Sciences' },
    { value: 'humanities', label: 'Humanities' },
    { value: 'languages',  label: 'Languages' },
    { value: 'technical',  label: 'Technical' },
    { value: 'arts',       label: 'Arts' },
    { value: 'sports',     label: 'Sports' },
    { value: 'other',      label: 'Other' },
]

export default function SubjectsIndex({ subjects }) {
    const [deleteTarget, setDelete] = useState(null)
    const [search, setSearch]       = useState('')

    const filtered = subjects.filter(s =>
        !search || s.name.toLowerCase().includes(search.toLowerCase()) ||
        s.code.toLowerCase().includes(search.toLowerCase())
    )

    // Group by category
    const grouped = CATEGORIES.map(cat => ({
        ...cat,
        items: filtered.filter(s => s.category === cat.value),
    })).filter(g => g.items.length > 0)

    const confirmDelete = () => {
        router.delete(`/admin/subjects/${deleteTarget.id}`, {
            onSuccess: () => setDelete(null),
        })
    }

    return (
        <>
            <Head title="Subjects" />
            <AdminLayout title="Subjects">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Subjects</h2>
                            <p className="page-subtitle">{subjects.length} subject{subjects.length !== 1 ? 's' : ''} configured</p>
                        </div>
                        <Link href="/admin/subjects/create" className="btn-primary">
                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" />
                            </svg>
                            New Subject
                        </Link>
                    </div>

                    {/* Search */}
                    <div className="card p-4">
                        <input
                            type="text"
                            className="input max-w-sm"
                            placeholder="Search subjects…"
                            value={search}
                            onChange={e => setSearch(e.target.value)}
                        />
                    </div>

                    {subjects.length === 0 ? (
                        <div className="card">
                            <EmptyState
                                title="No subjects yet"
                                description="Create your first subject to start recording results."
                                action={<Link href="/admin/subjects/create" className="btn-primary">Create Subject</Link>}
                            />
                        </div>
                    ) : (
                        <div className="space-y-6">
                            {grouped.map(group => (
                                <div key={group.value}>
                                    <h3 className="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-3">
                                        {group.label}
                                    </h3>
                                    <div className="card overflow-hidden">
                                        <table className="table">
                                            <thead>
                                                <tr>
                                                    <th>Subject</th>
                                                    <th>Code</th>
                                                    <th>School pool</th>
                                                    <th>Pass / Max</th>
                                                    <th>Classes</th>
                                                    <th>Teachers</th>
                                                    <th>Status</th>
                                                    <th className="text-right">Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {group.items.map(subject => (
                                                    <tr key={subject.id}>
                                                        <td>
                                                            <Link
                                                                href={`/admin/subjects/${subject.id}`}
                                                                className="font-medium text-slate-900 hover:text-blue-700"
                                                            >
                                                                {subject.name}
                                                            </Link>
                                                            {subject.is_compulsory && (
                                                                <span className="ml-2 badge-blue text-xs">Compulsory</span>
                                                            )}
                                                        </td>
                                                        <td>
                                                            <code className="text-xs bg-slate-100 text-slate-700 px-1.5 py-0.5 rounded font-mono">
                                                                {subject.code}
                                                            </code>
                                                        </td>
                                                        <td className="text-slate-600 text-xs">{subject.school_level?.name ?? 'Unassigned'}{subject.section ? ` · ${subject.section === 'junior' ? 'Junior' : 'Senior'}` : ''}</td>
                                                        <td className="text-slate-600 text-xs">
                                                            {subject.pass_mark} / {subject.max_mark}
                                                        </td>
                                                        <td className="text-slate-600">{subject.classes_count}</td>
                                                        <td className="text-slate-600">{subject.teachers_count}</td>
                                                        <td>
                                                            <span className={subject.is_active ? 'badge-green' : 'badge-gray'}>
                                                                {subject.is_active ? 'Active' : 'Inactive'}
                                                            </span>
                                                        </td>
                                                        <td className="text-right">
                                                            <div className="flex items-center gap-1 justify-end">
                                                                <Link href={`/admin/subjects/${subject.id}`} className="btn-ghost px-2 py-1 text-xs">View</Link>
                                                                <Link href={`/admin/subjects/${subject.id}/edit`} className="btn-ghost px-2 py-1 text-xs">Edit</Link>
                                                                <button onClick={() => setDelete(subject)} className="btn-ghost px-2 py-1 text-xs text-red-600">Delete</button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                <ConfirmModal
                    open={!!deleteTarget}
                    title="Delete subject"
                    message={`Delete "${deleteTarget?.name}"? Subjects with results cannot be deleted — deactivate instead.`}
                    confirmLabel="Delete"
                    dangerous
                    onConfirm={confirmDelete}
                    onCancel={() => setDelete(null)}
                />
            </AdminLayout>
        </>
    )
}
