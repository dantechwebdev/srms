import { Head, useForm } from '@inertiajs/react'
import AdminLayout from '../../../components/layout/AdminLayout'

export default function SchoolLevelsIndex({ levels = [] }) {
    const levelsForm = useForm({
        levels: levels.filter((level) => level.is_active).map((level) => level.code),
    })
    const accountForm = useForm({
        school_level_id: levels.find((level) => level.is_active && !level.admin)?.id?.toString() ?? '',
        name: '',
    })

    const toggleLevel = (code, checked) => {
        levelsForm.setData(
            'levels',
            checked
                ? [...levelsForm.data.levels, code]
                : levelsForm.data.levels.filter((value) => value !== code)
        )
    }

    const activateLevels = (e) => {
        e.preventDefault()
        levelsForm.put('/admin/school-levels')
    }

    const createAdmin = (e) => {
        e.preventDefault()
        accountForm.post('/admin/level-admins', {
            onSuccess: () => accountForm.reset('name'),
        })
    }

    const availableLevels = levels.filter((level) => level.is_active && !level.admin)

    return (
        <>
            <Head title="School Levels" />
            <AdminLayout title="School Levels">
                <div className="mx-auto max-w-5xl space-y-6">
                    <div className="page-header">
                        <div>
                            <h2 className="page-title">School structure</h2>
                            <p className="page-subtitle">
                                Activate the levels your school operates. Secondary includes both Junior and Senior sections.
                            </p>
                        </div>
                    </div>

                    <section className="card p-6">
                        <h3 className="font-semibold text-slate-900">Active school levels</h3>
                        <p className="mt-1 text-sm text-slate-500">
                            These settings define which workspaces are available in this school.
                        </p>

                        <form onSubmit={activateLevels} className="mt-5 space-y-4">
                            <div className="grid gap-3 sm:grid-cols-3">
                                {levels.map((level) => (
                                    <label key={level.id} className="flex items-start gap-3 rounded-lg border border-slate-200 p-4">
                                        <input
                                            type="checkbox"
                                            checked={levelsForm.data.levels.includes(level.code)}
                                            onChange={(e) => toggleLevel(level.code, e.target.checked)}
                                            disabled={Boolean(level.admin) && level.is_active}
                                            className="mt-1"
                                        />
                                        <span>
                                            <span className="block font-medium text-slate-800">{level.name}</span>
                                            <span className="mt-1 block text-xs text-slate-500">
                                                {level.code === 'secondary' ? 'Junior and Senior Secondary' : level.name}
                                            </span>
                                            {level.admin && (
                                                <span className="mt-2 block text-xs text-slate-500">
                                                    Assigned: {level.admin.name} · {level.admin.login_id}
                                                    <br />Recovery: {level.admin.recovery_method ? `${level.admin.recovery_method}: ${level.admin.recovery_contact}` : 'Not configured'}
                                                    <br />{level.admin.recovery_verified_at ? 'Recovery verified' : 'Recovery unverified'}
                                                </span>
                                            )}
                                        </span>
                                    </label>
                                ))}
                            </div>
                            {levelsForm.errors.levels && <p className="form-error">{levelsForm.errors.levels}</p>}
                            <button type="submit" disabled={levelsForm.processing} className="btn-primary">
                                {levelsForm.processing ? 'Saving…' : 'Save school levels'}
                            </button>
                        </form>
                    </section>

                    <section className="card p-6">
                        <h3 className="font-semibold text-slate-900">Create a Level Admin</h3>
                        <p className="mt-1 text-sm text-slate-500">
                            One Level Admin account can be assigned to each active school level.
                        </p>

                        <form onSubmit={createAdmin} className="mt-5 grid gap-4 sm:grid-cols-2">
                            <div>
                                <label className="label" htmlFor="school_level_id">School level</label>
                                <select
                                    id="school_level_id"
                                    className={`input ${accountForm.errors.school_level_id ? 'input-error' : ''}`}
                                    value={accountForm.data.school_level_id}
                                    onChange={(e) => accountForm.setData('school_level_id', e.target.value)}
                                >
                                    <option value="">Choose an active level</option>
                                    {availableLevels.map((level) => (
                                        <option key={level.id} value={level.id}>{level.name}</option>
                                    ))}
                                </select>
                                {accountForm.errors.school_level_id && <p className="form-error">{accountForm.errors.school_level_id}</p>}
                            </div>

                            <div>
                                <label className="label" htmlFor="name">Level Admin name</label>
                                <input
                                    id="name"
                                    type="text"
                                    className={`input ${accountForm.errors.name ? 'input-error' : ''}`}
                                    value={accountForm.data.name}
                                    onChange={(e) => accountForm.setData('name', e.target.value)}
                                    placeholder="Full name"
                                />
                                {accountForm.errors.name && <p className="form-error">{accountForm.errors.name}</p>}
                            </div>

                            {accountForm.errors.general && (
                                <p className="form-error sm:col-span-2">{accountForm.errors.general}</p>
                            )}

                            <div className="sm:col-span-2">
                                <button
                                    type="submit"
                                    disabled={accountForm.processing || availableLevels.length === 0}
                                    className="btn-primary"
                                >
                                    {accountForm.processing ? 'Creating…' : 'Create Level Admin account'}
                                </button>
                            </div>
                        </form>
                    </section>

                    <section className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        Initial Login ID and temporary password are shown only in the one-time success message. Copy them immediately. The Level Admin must change the password and add a recovery contact on first login.
                    </section>
                </div>
            </AdminLayout>
        </>
    )
}
