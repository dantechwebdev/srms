import { Head, Link, router } from '@inertiajs/react'
import { useState } from 'react'
import AdminLayout from '../../components/layout/AdminLayout'
import { StatusBadge, EmptyState, Pagination, ConfirmModal } from '../../components/ui'
import { Avatar } from '../../components/ImageUpload'

const TEACHER_STATUS_COLORS = {
    active:    'badge-green',
    inactive:  'badge-gray',
    on_leave:  'badge-blue',
    suspended: 'badge-orange',
    resigned:  'badge-red',
    retired:   'badge-purple',
}

export default function TeachersIndex({ teachers, filters }) {
    const [search, setSearch]       = useState(filters?.search ?? '')
    const [status, setStatus]       = useState(filters?.status ?? '')
    const [deleteTarget, setDelete] = useState(null)

    const applyFilters = (overrides = {}) => {
        router.get('/admin/teachers', { search, status, ...overrides },
            { preserveState: true, replace: true })
    }

    const handleSearch = (e) => {
        e.preventDefault()
        applyFilters()
    }

    const confirmDelete = () => {
        router.delete(`/admin/teachers/${deleteTarget.id}`, {
            onSuccess: () => setDelete(null),
        })
    }

    return (
        <>
            <Head title="Teachers" />
            <AdminLayout title="Teachers">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">Teachers</h2>
                            <p className="page-subtitle">
                                {teachers.total} teacher{teachers.total !== 1 ? 's' : ''} registered
                            </p>
                        </div>
                        <Link href="/admin/teachers/create" className="btn-primary">
                            <PlusIcon />
                            Add Teacher
                        </Link>
                    </div>

                    {/* Filters */}
                    <div className="card p-4">
                        <form onSubmit={handleSearch} className="flex flex-wrap gap-3">
                            <div className="flex-1 min-w-48">
                                <input
                                    type="text"
                                    className="input"
                                    placeholder="Search by name, employee no. or TSC no…"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                />
                            </div>
                            <select
                                className="input w-40"
                                value={status}
                                onChange={(e) => { setStatus(e.target.value); applyFilters({ status: e.target.value }) }}
                            >
                                <option value="">All statuses</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="on_leave">On Leave</option>
                                <option value="suspended">Suspended</option>
                                <option value="resigned">Resigned</option>
                                <option value="retired">Retired</option>
                            </select>
                            <button type="submit" className="btn-primary">Search</button>
                            {(filters?.search || filters?.status) && (
                                <button type="button" className="btn-secondary"
                                    onClick={() => { setSearch(''); setStatus(''); router.get('/admin/teachers') }}>
                                    Clear
                                </button>
                            )}
                        </form>
                    </div>

                    {/* Table */}
                    <div className="card overflow-hidden">
                        {teachers.data.length === 0 ? (
                            <EmptyState
                                title="No teachers found"
                                description="Add your first teacher to get started."
                                action={
                                    <div className="flex flex-wrap gap-2 justify-center">
                                        <Link href="/admin/teachers/create" className="btn-primary">Add Teacher</Link>
                                        <Link href="/admin/import?entity=teachers" className="btn-secondary">Import from CSV</Link>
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
                                                <th>Employee No.</th>
                                                <th>Specialization</th>
                                                <th>Classes</th>
                                                <th>Status</th>
                                                <th>Joined</th>
                                                <th className="text-right">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {teachers.data.map((teacher) => (
                                                <tr key={teacher.id}>
                                                    <td>
                                                        <div className="flex items-center gap-3">
                                                            <Avatar photoUrl={teacher.photo_url} firstName={teacher.first_name} lastName={teacher.last_name} />
                                                            <div>
                                                                <Link
                                                                    href={`/admin/teachers/${teacher.id}`}
                                                                    className="font-medium text-slate-900 hover:text-blue-700"
                                                                >
                                                                    {teacher.full_name}
                                                                </Link>
                                                                <p className="text-xs text-slate-400">{teacher.email}</p>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td className="font-mono text-xs text-slate-600">
                                                        {teacher.employee_number}
                                                    </td>
                                                    <td className="text-slate-600">
                                                        {teacher.specialization ?? '—'}
                                                    </td>
                                                    <td>
                                                        {teacher.classes?.length > 0
                                                            ? teacher.classes.map(c => c.name).join(', ')
                                                            : <span className="text-slate-400">None</span>
                                                        }
                                                    </td>
                                                    <td>
                                                        <span className={TEACHER_STATUS_COLORS[teacher.status] ?? 'badge-gray'}>
                                                            {teacher.status.replace('_', ' ')}
                                                        </span>
                                                    </td>
                                                    <td className="text-slate-500">
                                                        {new Date(teacher.date_joined).toLocaleDateString()}
                                                    </td>
                                                    <td className="text-right">
                                                        <div className="flex items-center gap-1 justify-end">
                                                            <Link href={`/admin/teachers/${teacher.id}`} className="btn-ghost px-2 py-1 text-xs">View</Link>
                                                            <Link href={`/admin/teachers/${teacher.id}/edit`} className="btn-ghost px-2 py-1 text-xs">Edit</Link>
                                                            <button onClick={() => setDelete(teacher)} className="btn-ghost px-2 py-1 text-xs text-red-600">Remove</button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                <Pagination meta={teachers} onPageChange={(page) => applyFilters({ page })} />
                            </>
                        )}
                    </div>
                </div>

                <ConfirmModal
                    open={!!deleteTarget}
                    title="Remove teacher"
                    message={`Remove ${deleteTarget?.full_name} from the system? Their user account will be deactivated.`}
                    confirmLabel="Remove"
                    dangerous
                    onConfirm={confirmDelete}
                    onCancel={() => setDelete(null)}
                />
            </AdminLayout>
        </>
    )
}

function PlusIcon() {
    return <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" /></svg>
}
