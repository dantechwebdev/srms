import { Field, Input, Select } from '../../components/ui'
import { useLearnerTerms } from '../../hooks/useLabels'

export const CATEGORIES = [
    { value: 'core',       label: 'Core / Compulsory' },
    { value: 'sciences',   label: 'Sciences' },
    { value: 'humanities', label: 'Humanities & Social Studies' },
    { value: 'languages',  label: 'Languages' },
    { value: 'technical',  label: 'Technical & Vocational' },
    { value: 'arts',       label: 'Arts & Creative' },
    { value: 'sports',     label: 'Sports & Physical Education' },
    { value: 'other',      label: 'Other' },
]

export default function SubjectForm({ data, setData, errors, schoolLevels = [] }) {
    const { term: learnerTerm, terms: learnerTerms, label: learnerLabel, labels: learnerLabels } = useLearnerTerms()
    const selectedLevel = schoolLevels.find((level) => String(level.id) === String(data.school_level_id))
    return (
        <div className="space-y-6">
            {/* Core details */}
            <section className="card p-6">
                <h3 className="font-semibold text-slate-800 mb-4 pb-2 border-b border-slate-100">
                    Subject Details
                </h3>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <Field label="School level" error={errors?.school_level_id} required>
                        <Select
                            name="school_level_id"
                            value={data.school_level_id}
                            onChange={e => {
                                setData('school_level_id', e.target.value)
                                const nextLevel = schoolLevels.find((level) => String(level.id) === e.target.value)
                                setData('section', nextLevel?.code === 'secondary' ? '' : 'general')
                            }}
                            error={errors?.school_level_id}
                        >
                            <option value="">Choose a level</option>
                            {schoolLevels.map(level => (
                                <option key={level.id} value={level.id}>{level.name}</option>
                            ))}
                        </Select>
                    </Field>

                    {selectedLevel?.code === 'secondary' && (
                        <Field label="Secondary section" error={errors?.section} required>
                            <Select
                                name="section"
                                value={data.section}
                                onChange={e => setData('section', e.target.value)}
                                error={errors?.section}
                            >
                                <option value="">Choose Junior or Senior</option>
                                <option value="junior">Junior Secondary</option>
                                <option value="senior">Senior Secondary</option>
                            </Select>
                        </Field>
                    )}

                    <Field label="Subject name" error={errors?.name} required>
                        <Input
                            name="name"
                            value={data.name}
                            onChange={e => setData('name', e.target.value)}
                            error={errors?.name}
                            placeholder="e.g. Mathematics"
                            autoFocus
                        />
                    </Field>

                    <Field label="Subject code" error={errors?.code} required>
                        <Input
                            name="code"
                            value={data.code}
                            onChange={e => setData('code', e.target.value.toUpperCase())}
                            error={errors?.code}
                            placeholder="e.g. MATH"
                            maxLength={20}
                            className="uppercase"
                        />
                        <p className="text-xs text-slate-400 mt-1">Use a level-specific code, e.g. JSMATH for Junior or SSMATH for Senior Mathematics.</p>
                    </Field>

                    <Field label="Category" error={errors?.category} required>
                        <Select
                            name="category"
                            value={data.category}
                            onChange={e => setData('category', e.target.value)}
                            error={errors?.category}
                        >
                            <option value="">Select category</option>
                            {CATEGORIES.map(c => (
                                <option key={c.value} value={c.value}>{c.label}</option>
                            ))}
                        </Select>
                    </Field>

                    <div className="flex flex-col gap-3 pt-1">
                        <label className="flex items-center gap-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                checked={data.is_compulsory}
                                onChange={e => setData('is_compulsory', e.target.checked)}
                                className="w-4 h-4 rounded border-slate-300 text-blue-600"
                            />
                            <span>Compulsory subject</span>
                        </label>
                        <label className="flex items-center gap-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                checked={data.is_active}
                                onChange={e => setData('is_active', e.target.checked)}
                                className="w-4 h-4 rounded border-slate-300 text-blue-600"
                            />
                            <span>Active (available for results entry)</span>
                        </label>
                    </div>

                    <Field label="Description" error={errors?.description} className="sm:col-span-2">
                        <textarea
                            className="input resize-none"
                            rows={2}
                            value={data.description ?? ''}
                            onChange={e => setData('description', e.target.value)}
                            placeholder="Optional description"
                        />
                    </Field>
                </div>
            </section>

            {/* Marking scheme */}
            <section className="card p-6">
                <h3 className="font-semibold text-slate-800 mb-4 pb-2 border-b border-slate-100">
                    Marking Scheme
                </h3>
                <div className="grid grid-cols-2 gap-4 max-w-sm">
                    <Field label="Maximum mark" error={errors?.max_mark} required>
                        <Input
                            type="number"
                            name="max_mark"
                            min={1}
                            max={1000}
                            value={data.max_mark}
                            onChange={e => setData('max_mark', e.target.value)}
                            error={errors?.max_mark}
                        />
                    </Field>

                    <Field label="Pass mark" error={errors?.pass_mark} required>
                        <Input
                            type="number"
                            name="pass_mark"
                            min={0}
                            max={data.max_mark}
                            value={data.pass_mark}
                            onChange={e => setData('pass_mark', e.target.value)}
                            error={errors?.pass_mark}
                        />
                    </Field>
                </div>
                <p className="text-xs text-slate-400 mt-2">
                    {learnerLabels} scoring below the pass mark will be flagged in reports.
                </p>
            </section>
        </div>
    )
}
