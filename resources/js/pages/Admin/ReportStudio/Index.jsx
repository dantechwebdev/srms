import { Head, Link, router, usePage } from '@inertiajs/react'
import { useMemo, useRef, useState } from 'react'
import AdminLayout from '../../../components/layout/AdminLayout'

const clone = v => JSON.parse(JSON.stringify(v))

function xsrf() {
    const m = document.cookie.match(/XSRF-TOKEN=([^;]+)/)
    return m ? decodeURIComponent(m[1]) : ''
}

export default function ReportStudioIndex({
    module, gallery = [], categories = [], active_template_id,
    capabilities = {}, components = [], bindings = [], table_columns = {},
    students = [], exam_sessions = [],
}) {
    const { errors, flash } = usePage().props
    const [category, setCategory] = useState(module.code)
    const [tab, setTab] = useState('gallery')
    const own = gallery.filter(t => t.compatible)
    const [selectedId, setSelectedId] = useState(active_template_id ?? own[0]?.id)
    const selected = own.find(t => t.id === selectedId) ?? own[0]
    const inCategory = gallery.filter(t => t.module_code === category)

    // ---- personalization ----
    const [pers, setPers] = useState(() => clone(selected?.personalization ?? {}))
    const selectTemplate = t => {
        if (!t.compatible) return
        setSelectedId(t.id)
        setPers(clone(t.personalization ?? {}))
        setDesign(clone(t.design))
        setHistory([]); setFuture([]); setSelectedComponent(null)
    }

    // ---- editor ----
    const [design, setDesign] = useState(() => clone(selected?.design ?? { page: {}, theme: {}, components: [] }))
    const [history, setHistory] = useState([])
    const [future, setFuture] = useState([])
    const [selectedComponent, setSelectedComponent] = useState(null)
    const [zoom, setZoom] = useState(0.55)
    const [previewMode, setPreviewMode] = useState('sample')
    const [previewStudent, setPreviewStudent] = useState('')
    const [previewSession, setPreviewSession] = useState('')
    const [previewHtml, setPreviewHtml] = useState('')
    const [previewBusy, setPreviewBusy] = useState(false)
    const previewRef = useRef(null)

    const componentMeta = useMemo(() => Object.fromEntries(components.map(c => [c.type, c])), [components])
    const current = design.components?.find(c => c.id === selectedComponent)

    const mutate = next => {
        setHistory(h => [...h.slice(-49), clone(design)])
        setFuture([])
        setDesign(next)
    }
    const undo = () => {
        if (!history.length) return
        setFuture(f => [clone(design), ...f])
        setDesign(history[history.length - 1])
        setHistory(history.slice(0, -1))
    }
    const redo = () => {
        if (!future.length) return
        setHistory(h => [...h, clone(design)])
        setDesign(future[0]); setFuture(future.slice(1))
    }
    const updateComponent = (id, patch) => mutate({
        ...design,
        components: design.components.map(c => c.id === id ? { ...c, ...patch } : c),
    })
    const move = (id, dir) => {
        const list = [...design.components]
        const i = list.findIndex(c => c.id === id)
        const j = i + dir
        if (j < 0 || j >= list.length) return
        ;[list[i], list[j]] = [list[j], list[i]]
        mutate({ ...design, components: list })
    }
    const addComponent = type => {
        const meta = componentMeta[type]
        const component = {
            id: `${type}_${Date.now().toString(36)}`, type, visible: true,
            props: clone(meta.defaults ?? {}),
            style: { align: 'left', padding: 12, border: 'none', background: '', color: '', font_size: 13, width: 100 },
        }
        mutate({ ...design, components: [...design.components, component] })
        setSelectedComponent(component.id)
    }
    const removeComponent = id => mutate({
        ...design, components: design.components.filter(c => c.id !== id),
    })

    const runPreview = async (print = false) => {
        setPreviewBusy(true)
        try {
            const res = await fetch('/admin/report-studio/preview', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf(), Accept: 'text/html' },
                body: JSON.stringify({
                    design, personalization: pers, mode: previewMode,
                    student_id: previewStudent || null, exam_session_id: previewSession || null,
                }),
            })
            const html = await res.text()
            setPreviewHtml(html)
            if (print) {
                const w = window.open('', '_blank')
                w.document.write(html); w.document.close(); w.focus(); w.print()
            }
        } finally { setPreviewBusy(false) }
    }

    const post = (url, data = {}) => router.post(url, data, { preserveScroll: true })
    const previewSrc = t => t.id
        ? `/admin/report-studio/preview?template_id=${t.id}&mode=sample`
        : `/admin/report-studio/preview?system_key=${t.system_key}&mode=sample`

    return (
        <>
            <Head title="Report Card Studio" />
            <AdminLayout title="Report Card Studio">
                <div className="space-y-5">
                    <div className="page-header">
                        <div>
                            <p className="eyebrow">{module.name} module</p>
                            <h2 className="page-title">Report Card Studio</h2>
                            <p className="page-subtitle">
                                Choose a template category, preview real rendered designs, personalize,
                                and activate for this module. Each module keeps its own active template.
                            </p>
                        </div>
                        <div className="flex gap-2">
                            <span className={capabilities.premium ? 'badge-green' : 'badge-blue'}>
                                {capabilities.premium ? 'Premium plan' : 'Free plan'}
                            </span>
                            <Link href="/admin/report-studio/centre" className="btn-secondary">Reporting Centre</Link>
                        </div>
                    </div>

                    {flash?.success && <div role="status" className="px-4 py-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-800">{flash.success}</div>}
                    {Object.values(errors ?? {}).length > 0 && (
                        <div role="alert" className="px-4 py-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-800">
                            {Object.values(errors).join(' ')}
                        </div>
                    )}

                    {/* Category selector — first step of the gallery */}
                    <div className="grid gap-3 sm:grid-cols-3" role="tablist" aria-label="Template categories">
                        {categories.map(c => (
                            <button key={c.code} role="tab" aria-selected={category === c.code}
                                onClick={() => setCategory(c.code)}
                                className={`panel text-left px-5 py-4 ${category === c.code ? 'ring-2 ring-blue-600' : ''}`}>
                                <span className="text-base font-semibold capitalize">{c.label}</span>
                                {c.code === module.code && <span className="badge-green ml-2">Your module</span>}
                                <span className="block text-sm text-slate-500 mt-1">{c.blurb}</span>
                                <span className="block text-xs text-slate-400 mt-1">
                                    {gallery.filter(t => t.module_code === c.code).length} templates
                                </span>
                            </button>
                        ))}
                    </div>

                    <div className="flex flex-wrap gap-2" role="tablist" aria-label="Studio sections">
                        {[['gallery', 'Gallery'], ['personalize', 'Quick Personalize'], ['editor', 'Design Editor']].map(([key, label]) => (
                            <button key={key} onClick={() => setTab(key)}
                                className={tab === key ? 'btn-primary' : 'btn-secondary'}>
                                {label}{key === 'editor' && !capabilities.advanced_editor ? ' (Premium)' : ''}
                            </button>
                        ))}
                    </div>

                    {tab === 'gallery' && (
                        <section className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {inCategory.map(t => (
                                <article key={t.system_key ?? t.id} className="panel overflow-hidden">
                                    <div className="bg-slate-100" style={{ height: 300, overflow: 'hidden' }}>
                                        <iframe title={`${t.name} preview`} src={previewSrc(t)} loading="lazy"
                                            style={{ width: '200%', height: 600, transform: 'scale(0.5)', transformOrigin: 'top left', border: 0, pointerEvents: 'none' }} />
                                    </div>
                                    <div className="px-5 py-4 space-y-2">
                                        <div className="flex items-center gap-2 flex-wrap">
                                            <h3 className="font-semibold">{t.name}</h3>
                                            <span className={t.tier === 'premium' ? 'badge-gold' : 'badge-green'}>
                                                {t.tier === 'premium' ? 'Premium' : 'Free'}
                                            </span>
                                            {t.is_active && <span className="badge-blue">Active</span>}
                                            {!t.compatible && <span className="badge-red">Other module</span>}
                                        </div>
                                        <p className="text-sm text-slate-500">{t.description}</p>
                                        <ul className="flex flex-wrap gap-1 text-xs text-slate-500">
                                            <li className="badge-gray capitalize">{t.module_code}</li>
                                            <li className="badge-gray">{t.tags?.classes}</li>
                                            <li className="badge-gray">{t.tags?.report_type}</li>
                                            <li className="badge-gray capitalize">{t.orientation} · {t.page_size}</li>
                                            <li className="badge-gray">v{t.version}</li>
                                            <li className="badge-gray capitalize">{t.status}</li>
                                        </ul>
                                        <div className="flex flex-wrap gap-2 pt-1">
                                            <a className="btn-secondary" target="_blank" rel="noreferrer" href={previewSrc(t)}>Preview</a>
                                            {t.compatible ? (
                                                <>
                                                    <button className="btn-secondary" onClick={() => { selectTemplate(t); setTab('personalize') }}>Personalize</button>
                                                    <button className="btn-secondary" onClick={() => { selectTemplate(t); setTab('editor') }}>Customize</button>
                                                    <button className="btn-secondary disabled:opacity-50" disabled={!capabilities.custom_templates}
                                                        title={capabilities.custom_templates ? '' : 'Premium feature'}
                                                        onClick={() => post(`/admin/report-studio/templates/${t.id}/duplicate`)}>Duplicate</button>
                                                    {!t.is_active && t.status !== 'archived' && (
                                                        <button className="btn-primary disabled:opacity-50"
                                                            disabled={t.tier === 'premium' && !capabilities.premium_templates}
                                                            title={t.tier === 'premium' && !capabilities.premium_templates ? 'Premium template' : ''}
                                                            onClick={() => post(`/admin/report-studio/templates/${t.id}/activate`)}>Activate</button>
                                                    )}
                                                    {t.status === 'archived'
                                                        ? <button className="btn-secondary" onClick={() => post(`/admin/report-studio/templates/${t.id}/restore`)}>Restore</button>
                                                        : !t.is_active && <button className="btn-secondary" onClick={() => post(`/admin/report-studio/templates/${t.id}/archive`)}>Archive</button>}
                                                </>
                                            ) : (
                                                <span className="text-xs text-slate-400 self-center">
                                                    Preview only — activation is module-specific.
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </section>
                    )}

                    {tab === 'personalize' && selected && (
                        <section className="panel px-5 py-5 space-y-4">
                            <div>
                                <h3 className="panel-title">Quick personalize — {selected.name}</h3>
                                <p className="panel-sub">Included on every plan. Applies to newly generated reports; issued reports never change.</p>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2">
                                {[['header_title', 'Header title'], ['header_subtitle', 'Header subtitle'],
                                  ['footer_text', 'Footer text'], ['stamp_text', 'Stamp text'],
                                  ['teacher_signature_name', 'Class teacher signature name'],
                                  ['teacher_signature_title', 'Class teacher title'],
                                  ['principal_signature_name', 'Principal signature name'],
                                  ['principal_signature_title', 'Principal title']].map(([key, label]) => (
                                    <label key={key} className="text-sm">{label}
                                        <input className="input mt-1 w-full" value={pers[key] ?? ''}
                                            onChange={e => setPers({ ...pers, [key]: e.target.value })} />
                                    </label>
                                ))}
                                <label className="text-sm">Primary colour
                                    <input type="color" className="input mt-1 w-full" value={pers.primary_color || '#1d4ed8'}
                                        onChange={e => setPers({ ...pers, primary_color: e.target.value })} />
                                </label>
                                <label className="text-sm">Accent colour
                                    <input type="color" className="input mt-1 w-full" value={pers.accent_color || '#0f766e'}
                                        onChange={e => setPers({ ...pers, accent_color: e.target.value })} />
                                </label>
                                <label className="text-sm">Orientation
                                    <select className="input mt-1 w-full" value={pers.orientation ?? ''}
                                        onChange={e => setPers({ ...pers, orientation: e.target.value || null })}>
                                        <option value="">Template default</option>
                                        <option value="portrait">Portrait</option>
                                        <option value="landscape">Landscape</option>
                                    </select>
                                </label>
                            </div>
                            <div className="flex flex-wrap gap-4 text-sm">
                                <label><input type="checkbox" checked={pers.show_photo !== false}
                                    onChange={e => setPers({ ...pers, show_photo: e.target.checked })} /> Show photo</label>
                                <label><input type="checkbox" checked={pers.show_stamp !== false}
                                    onChange={e => setPers({ ...pers, show_stamp: e.target.checked })} /> Show stamp</label>
                            </div>
                            <fieldset>
                                <legend className="text-sm font-medium mb-2">Sections</legend>
                                <div className="flex flex-wrap gap-3 text-sm">
                                    {components.filter(c => !c.mandatory).map(c => (
                                        <label key={c.type}>
                                            <input type="checkbox"
                                                checked={pers.sections?.[c.type] !== false}
                                                onChange={e => setPers({ ...pers, sections: { ...(pers.sections ?? {}), [c.type]: e.target.checked } })} /> {c.label}
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                            <div className="flex gap-2">
                                <button className="btn-primary"
                                    onClick={() => post(`/admin/report-studio/templates/${selected.id}/personalize`, pers)}>
                                    Save personalization
                                </button>
                                <button className="btn-secondary" onClick={() => runPreview()}>Preview</button>
                            </div>
                            {previewHtml && <PreviewFrame html={previewHtml} zoom={zoom} frameRef={previewRef} />}
                        </section>
                    )}

                    {tab === 'editor' && selected && (
                        <section className="panel px-5 py-5 space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h3 className="panel-title">Design editor — {selected.name} v{selected.version}</h3>
                                    <p className="panel-sub">Structured layout editor. Mandatory sections cannot be removed; data fields are fixed bindings.</p>
                                </div>
                                <div className="flex flex-wrap gap-2" role="toolbar" aria-label="Editor toolbar">
                                    <button className="btn-secondary" onClick={undo} disabled={!history.length}>Undo</button>
                                    <button className="btn-secondary" onClick={redo} disabled={!future.length}>Redo</button>
                                    <label className="text-sm self-center">Zoom
                                        <input type="range" min="0.3" max="1" step="0.05" value={zoom}
                                            onChange={e => setZoom(Number(e.target.value))} className="ml-2 align-middle" />
                                    </label>
                                    <button className="btn-secondary" disabled={previewBusy} onClick={() => runPreview()}>Preview</button>
                                    <button className="btn-secondary" disabled={previewBusy} onClick={() => runPreview(true)}>Print</button>
                                    <button className="btn-primary disabled:opacity-50" disabled={!capabilities.advanced_editor}
                                        title={capabilities.advanced_editor ? '' : 'Premium feature'}
                                        onClick={() => post(`/admin/report-studio/templates/${selected.id}/design`, { design })}>
                                        Save design
                                    </button>
                                    {!selected.is_active && (
                                        <button className="btn-secondary"
                                            onClick={() => post(`/admin/report-studio/templates/${selected.id}/activate`)}>Activate</button>
                                    )}
                                    <button className="btn-secondary"
                                        onClick={() => post(`/admin/report-studio/templates/${selected.id}/restore`)}>
                                        Restore original
                                    </button>
                                </div>
                            </div>
                            {!capabilities.advanced_editor && (
                                <p className="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">
                                    The advanced editor is a premium feature. You can explore the layout and preview,
                                    and quick personalization, the standard gallery, generation and PDF export remain free.
                                </p>
                            )}

                            <div className="grid gap-3 sm:grid-cols-4 text-sm">
                                <label>Page size
                                    <select className="input mt-1 w-full" value={design.page?.size ?? 'A4'}
                                        onChange={e => mutate({ ...design, page: { ...design.page, size: e.target.value } })}>
                                        {['A4', 'A5', 'Letter'].map(s => <option key={s}>{s}</option>)}
                                    </select></label>
                                <label>Orientation
                                    <select className="input mt-1 w-full" value={design.page?.orientation ?? 'portrait'}
                                        onChange={e => mutate({ ...design, page: { ...design.page, orientation: e.target.value } })}>
                                        <option value="portrait">Portrait</option><option value="landscape">Landscape</option>
                                    </select></label>
                                <label>Primary colour
                                    <input type="color" className="input mt-1 w-full" value={design.theme?.primary ?? '#1d4ed8'}
                                        onChange={e => mutate({ ...design, theme: { ...design.theme, primary: e.target.value } })} /></label>
                                <label>Font
                                    <select className="input mt-1 w-full" value={design.theme?.font ?? 'Helvetica'}
                                        onChange={e => mutate({ ...design, theme: { ...design.theme, font: e.target.value } })}>
                                        {['Helvetica', 'Georgia', 'Times', 'Verdana'].map(f => <option key={f}>{f}</option>)}
                                    </select></label>
                            </div>

                            <div className="grid gap-4 lg:grid-cols-[220px_1fr_280px]">
                                {/* Component panel */}
                                <div>
                                    <h4 className="text-sm font-semibold mb-2">Components</h4>
                                    <ul className="space-y-1">
                                        {components.map(c => (
                                            <li key={c.type} className="flex items-center justify-between gap-2 text-sm">
                                                <span>{c.label}{c.premium ? ' · Premium' : ''}{c.mandatory ? ' · Required' : ''}</span>
                                                <button className="btn-secondary px-2 py-1" onClick={() => addComponent(c.type)}
                                                    aria-label={`Add ${c.label}`}>Add</button>
                                            </li>
                                        ))}
                                    </ul>
                                </div>

                                {/* Canvas: ordered sections */}
                                <div>
                                    <h4 className="text-sm font-semibold mb-2">Canvas (top to bottom)</h4>
                                    <ol className="space-y-2">
                                        {design.components.map((c, i) => (
                                            <li key={c.id}
                                                className={`border rounded-lg px-3 py-2 text-sm ${selectedComponent === c.id ? 'border-blue-600 bg-blue-50' : 'border-slate-200'} ${c.visible ? '' : 'opacity-50'}`}>
                                                <button className="font-medium text-left" onClick={() => setSelectedComponent(c.id)}>
                                                    {i + 1}. {componentMeta[c.type]?.label ?? c.type}
                                                </button>
                                                <span className="float-right flex gap-1">
                                                    <button aria-label="Move up" className="btn-secondary px-2 py-0.5" onClick={() => move(c.id, -1)}>↑</button>
                                                    <button aria-label="Move down" className="btn-secondary px-2 py-0.5" onClick={() => move(c.id, 1)}>↓</button>
                                                    {!componentMeta[c.type]?.mandatory && (
                                                        <>
                                                            <button className="btn-secondary px-2 py-0.5"
                                                                onClick={() => updateComponent(c.id, { visible: !c.visible })}>
                                                                {c.visible ? 'Hide' : 'Show'}
                                                            </button>
                                                            <button className="btn-secondary px-2 py-0.5"
                                                                onClick={() => removeComponent(c.id)}>Remove</button>
                                                        </>
                                                    )}
                                                </span>
                                            </li>
                                        ))}
                                    </ol>
                                    <div className="flex flex-wrap gap-2 mt-4 text-sm items-end">
                                        <label>Preview data
                                            <select className="input mt-1" value={previewMode} onChange={e => setPreviewMode(e.target.value)}>
                                                <option value="sample">Sample learner</option>
                                                <option value="blank">Blank</option>
                                                <option value="actual">Actual learner</option>
                                            </select></label>
                                        {previewMode === 'actual' && (
                                            <>
                                                <label>Learner
                                                    <select className="input mt-1" value={previewStudent} onChange={e => setPreviewStudent(e.target.value)}>
                                                        <option value="">Select…</option>
                                                        {students.map(s => <option key={s.id} value={s.id}>{s.first_name} {s.last_name}</option>)}
                                                    </select></label>
                                                <label>Exam session
                                                    <select className="input mt-1" value={previewSession} onChange={e => setPreviewSession(e.target.value)}>
                                                        <option value="">Select…</option>
                                                        {exam_sessions.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                                                    </select></label>
                                            </>
                                        )}
                                        <button className="btn-secondary" disabled={previewBusy} onClick={() => runPreview()}>
                                            {previewBusy ? 'Rendering…' : 'Render preview'}
                                        </button>
                                    </div>
                                    {previewHtml && <PreviewFrame html={previewHtml} zoom={zoom} frameRef={previewRef} />}
                                </div>

                                {/* Properties panel */}
                                <div>
                                    <h4 className="text-sm font-semibold mb-2">Properties</h4>
                                    {!current && <p className="text-sm text-slate-500">Select a section on the canvas.</p>}
                                    {current && (
                                        <Properties component={current} meta={componentMeta[current.type]}
                                            bindings={bindings} tableColumns={table_columns}
                                            onChange={patch => updateComponent(current.id, patch)} />
                                    )}
                                </div>
                            </div>
                        </section>
                    )}
                </div>
            </AdminLayout>
        </>
    )
}

function PreviewFrame({ html, zoom, frameRef }) {
    return (
        <div className="border rounded-lg overflow-auto bg-white mt-3" style={{ maxHeight: 720 }}>
            <iframe ref={frameRef} title="Report preview" srcDoc={html}
                style={{ width: `${100 / zoom}%`, height: 1000, transform: `scale(${zoom})`, transformOrigin: 'top left', border: 0 }} />
        </div>
    )
}

function Properties({ component, meta, bindings, tableColumns, onChange }) {
    const style = component.style ?? {}
    const props = component.props ?? {}
    const setStyle = patch => onChange({ style: { ...style, ...patch } })
    const setProps = patch => onChange({ props: { ...props, ...patch } })
    return (
        <div className="space-y-3 text-sm">
            <p className="font-medium">{meta?.label}</p>
            <label className="block">Alignment
                <select className="input mt-1 w-full" value={style.align ?? 'left'}
                    onChange={e => setStyle({ align: e.target.value })}>
                    {['left', 'center', 'right'].map(a => <option key={a}>{a}</option>)}
                </select></label>
            <label className="block">Width %
                <input type="range" min="20" max="100" value={style.width ?? 100} className="w-full"
                    onChange={e => setStyle({ width: Number(e.target.value) })} /></label>
            <label className="block">Padding
                <input type="range" min="0" max="48" value={style.padding ?? 12} className="w-full"
                    onChange={e => setStyle({ padding: Number(e.target.value) })} /></label>
            <label className="block">Font size
                <input type="range" min="9" max="28" value={style.font_size ?? 13} className="w-full"
                    onChange={e => setStyle({ font_size: Number(e.target.value) })} /></label>
            <label className="block">Border
                <select className="input mt-1 w-full" value={style.border ?? 'none'}
                    onChange={e => setStyle({ border: e.target.value })}>
                    {['none', 'solid', 'dashed', 'double'].map(b => <option key={b}>{b}</option>)}
                </select></label>
            <label className="block">Background
                <input type="color" className="input mt-1 w-full" value={style.background || '#ffffff'}
                    onChange={e => setStyle({ background: e.target.value })} /></label>

            {Object.entries(props).map(([key, value]) => {
                if (key === 'columns') {
                    return (
                        <fieldset key={key}>
                            <legend className="font-medium">Table columns</legend>
                            {Object.entries(tableColumns).map(([col, label]) => (
                                <label key={col} className="flex gap-2 items-center">
                                    <input type="checkbox" checked={value.includes(col)} disabled={col === 'subject'}
                                        onChange={e => setProps({ columns: e.target.checked
                                            ? [...value, col] : value.filter(c => c !== col) })} />
                                    {label}
                                    {value.includes(col) && (
                                        <input type="number" min="4" max="70" className="input w-20 ml-auto"
                                            aria-label={`${label} width %`} placeholder="auto"
                                            value={props.column_widths?.[col] ?? ''}
                                            onChange={e => setProps({ column_widths: {
                                                ...(props.column_widths ?? {}),
                                                [col]: e.target.value === '' ? undefined : Number(e.target.value),
                                            } })} />
                                    )}
                                </label>
                            ))}
                        </fieldset>
                    )
                }
                if (key === 'column_widths') return null
                if (typeof value === 'boolean') {
                    return <label key={key} className="flex gap-2">
                        <input type="checkbox" checked={value}
                            onChange={e => setProps({ [key]: e.target.checked })} />
                        {key.replaceAll('_', ' ')}</label>
                }
                if (key === 'binding') {
                    return <label key={key} className="block">Field binding
                        <select className="input mt-1 w-full" value={value ?? ''}
                            onChange={e => setProps({ binding: e.target.value || null })}>
                            <option value="">None</option>
                            {bindings.map(b => <option key={b} value={b}>{b}</option>)}
                        </select></label>
                }
                if (key === 'text') {
                    return <label key={key} className="block">Text (use {'{{student.full_name}}'} bindings)
                        <textarea className="input mt-1 w-full" rows={3} value={value ?? ''}
                            onChange={e => setProps({ text: e.target.value })} /></label>
                }
                if (Array.isArray(value)) {
                    return <label key={key} className="block">{key.replaceAll('_', ' ')}
                        <input className="input mt-1 w-full" value={value.join(', ')}
                            onChange={e => setProps({ [key]: e.target.value.split(',').map(s => s.trim()).filter(Boolean) })} /></label>
                }
                return <label key={key} className="block">{key.replaceAll('_', ' ')}
                    <input className="input mt-1 w-full" value={value ?? ''}
                        type={typeof value === 'number' ? 'number' : 'text'}
                        onChange={e => setProps({ [key]: typeof value === 'number' ? Number(e.target.value) : e.target.value })} /></label>
            })}
        </div>
    )
}
