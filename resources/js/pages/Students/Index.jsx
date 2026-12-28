import { Head, Link, router, usePage } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { StatusBadge, EmptyState, Pagination, ConfirmModal } from '../../components/ui'
import { Avatar } from '../../components/ImageUpload'

export default function StudentsIndex({ students, filters }) {
    const { module: levelModule } = usePage().props
    const learner = levelModule?.learner_label ?? 'Learner'
    const learners = levelModule?.learner_label_plural ?? 'Learners'
    const learnerTerm = levelModule?.learner_term ?? 'learner'
    const learnerTermPlural = levelModule?.learner_term_plural ?? 'learners'
    const [search, setSearch]         = useState(filters?.search ?? '')
    const [statusFilter, setStatus]   = useState(filters?.status ?? '')
    const [deleteTarget, setDelete]   = useState(null)
    const [archiveTarget, setArchive] = useState(null)

    const applyFilters = (overrides = {}) => {
        router.get('/admin/students', {
            ...filters,
            search:   search,
            status:   statusFilter,
            ...overrides,
        }, { preserveState: true, replace: true })
    }

    const handleSearch = (e) => {
        e.preventDefault()
        applyFilters()
    }

    const confirmDelete = () => {
        router.delete(`/admin/students/${deleteTarget.id}`, {
            onSuccess: () => setDelete(null),
        })
    }

    const confirmArchive = () => {
        router.post(`/admin/students/${archiveTarget.id}/archive`, {}, {
            onSuccess: () => setArchive(null),
        })
    }

    return (
        <>
            <Head title={learners} />
            <AdminLayout title={learners}>
                <div className="space-y-5">
                    {/* Header */}
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">{learners}</h2>
                            <p className="page-subtitle">
                                {students.total} {students.total !== 1 ? learnerTermPlural : learnerTerm} enrolled
                            </p>
                        </div>
                        <Link href="/admin/students/create" className="btn-primary">
                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" />
                            </svg>
                            Enrol {learner}
                        </Link>
                    </div>

                    {/* Filters */}
                    <div className="card p-4">
                        <form onSubmit={handleSearch} className="flex flex-wrap gap-3">
                            <div className="flex-1 min-w-48">
                                <input
                                    type="text"
                                    className="input"
                                    placeholder="Search by name or admission number…"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                />
                            </div>
                            <select
                                className="input w-40"
                                value={statusFilter}
                                onChange={(e) => {
                                    setStatus(e.target.value)
                                    applyFilters({ status: e.target.value })
                                }}
                            >
                                <option value="">All statuses</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="transferred">Transferred</option>
                                <option value="graduated">Graduated</option>
                                <option value="suspended">Suspended</option>
                                <option value="archived">Archived</option>
                            </select>
                            <button type="submit" className="btn-primary">Search</button>
                            {(filters?.search || filters?.status) && (
                                <button
                                    type="button"
                                    className="btn-secondary"
                                    onClick={() => {
                                        setSearch('')
                                        setStatus('')
                                        router.get('/admin/students')
                                    }}
                                >
                                    Clear
                                </button>
                            )}
                        </form>
                    </div>

                    {/* Table */}
                    <div className="card overflow-hidden">
                        {students.data.length === 0 ? (
                            <EmptyState
                                title={`No ${learnerTermPlural} found`}
                                description={filters?.search
                                    ? `No results for "${filters.search}". Try a different search.`
                                    : `Get started by enrolling your first ${learnerTerm}.`}
                                action={
                                    <div className="flex flex-wrap gap-2 justify-center">
                                        <Link href="/admin/students/create" className="btn-primary">
                                            Enrol {learner}
                                        </Link>
                                        <Link href="/admin/import?entity=students" className="btn-secondary">
                                            Import from CSV
                                        </Link>
                                    </div>
                                }
                            />
                        ) : (
                            <>
                                <div className="table-wrapper">
                                    <table className="table">
                                        <thead>
                                            <tr>
                                                <th>Name</th>
                                                <th>Adm. No.</th>
                                                <th>School level</th>
                                                <th>Class</th>
                                                <th>Stream</th>
                                                <th>Status</th>
                                                <th>Admitted</th>
                                                <th className="text-right">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {students.data.map((student) => (
                                                <tr key={student.id}>
                                                    <td>
                                                        <div className="flex items-center gap-3">
                                                            <Avatar photoUrl={student.photo_url} firstName={student.first_name} lastName={student.last_name} />
                                                            <div>
                                                                <Link
                                                                    href={`/admin/students/${student.id}`}
                                                                    className="font-medium text-slate-900 hover:text-blue-700"
                                                                >
                                                                    {student.full_name}
                                                                </Link>
                                                                <p className="text-xs text-slate-400">{student.gender}</p>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td className="font-mono text-xs text-slate-600">
                                                        {student.admission_number}
                                                    </td>
                                                    <td>{student.school_level?.name ?? 'Unassigned'}</td>
                                                    <td>{student.class?.name ?? 'Not placed'}</td>
                                                    <td>{student.stream?.name ?? '—'}</td>
                                                    <td><StatusBadge status={student.status} /></td>
                                                    <td className="text-slate-500">
                                                        {new Date(student.admission_date).toLocaleDateString()}
                                                    </td>
                                                    <td className="text-right">
                                                        <div className="flex items-center gap-1 justify-end">
                                                            <Link
                                                                href={`/admin/students/${student.id}`}
                                                                className="btn-ghost px-2 py-1 text-xs"
                                                            >
                                                                View
                                                            </Link>
                                                            <Link
                                                                href={`/admin/students/${student.id}/edit`}
                                                                className="btn-ghost px-2 py-1 text-xs"
                                                            >
                                                                Edit
                                                            </Link>
                                                            <button
                                                                onClick={() => setArchive(student)}
                                                                className="btn-ghost px-2 py-1 text-xs text-amber-700"
                                                            >
                                                                Archive
                                                            </button>
                                                            <button
                                                                onClick={() => setDelete(student)}
                                                                className="btn-ghost px-2 py-1 text-xs text-red-600"
                                                            >
                                                                Delete
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                <Pagination
                                    meta={students}
                                    onPageChange={(page) => applyFilters({ page })}
                                />
                            </>
                        )}
                    </div>
                </div>

                {/* Modals */}
                <ConfirmModal
                    open={!!deleteTarget}
                    title={`Delete ${learnerTerm} record`}
                    message={`Permanently delete ${deleteTarget?.full_name}? This cannot be undone. ${learners} with results cannot be deleted — archive them instead.`}
                    confirmLabel="Delete"
                    dangerous
                    onConfirm={confirmDelete}
                    onCancel={() => setDelete(null)}
                />
                <ConfirmModal
                    open={!!archiveTarget}
                    title={`Archive ${learnerTerm}`}
                    message={`Archive ${archiveTarget?.full_name}? Their record is preserved but they will no longer appear in active lists.`}
                    confirmLabel="Archive"
                    onConfirm={confirmArchive}
                    onCancel={() => setArchive(null)}
                />
            </AdminLayout>
        </>
    )
}
