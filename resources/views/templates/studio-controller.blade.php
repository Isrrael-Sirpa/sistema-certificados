<script>
function certificateStudio(config) {
    const clone = value => JSON.parse(JSON.stringify(value));
    const stable = value => JSON.stringify(value, function (key, item) {
        return item && !Array.isArray(item) && typeof item === 'object'
            ? Object.keys(item).sort().reduce((result, property) => { result[property] = item[property]; return result; }, {})
            : item;
    });
    const clamp = (value, min, max) => Math.max(min, Math.min(max, Number(value) || 0));
    const round = value => Math.round(value * 100) / 100;
    const listeners = [];
    const handledKeys = new WeakSet();
    let historyTimer = null;
    let autoSaveTimer = null;
    let autoSaveRequested = false;
    let draftDatabasePromise = null;
    let resizeObserver = null;
    let savedState = '';
    let initialized = false;
    let destroyed = false;
    let allowNavigation = false;
    let pointerTarget = null;
    let pointerId = null;
    let gestureState = null;
    let gestureRedo = [];
    let ignoreCanvasClickTimer = null;
    let signatureGroupStart = null;
    let signatureLayoutTimer = null;
    let idSequence = 0;

    return {
        templateId: config.templateId,
        userId: config.userId,
        currentVersion: Number(config.currentVersion) || 1,
        name: config.name || '',
        category: config.category || 'institucional',
        orientation: config.orientation === 'portrait' ? 'portrait' : 'landscape',
        paperFormat: config.paperFormat || config.initialSchema?.page?.paper_format || 'a4',
        paperFormats: config.paperFormats || { a4: { name: 'A4', width_mm: 210, height_mm: 297 } },
        dynamicVariables: [
            { label: 'Beneficiario · nombre', token: '@{{beneficiario.nombre}}', group: 'Beneficiario' },
            { label: 'Beneficiario · documento', token: '@{{beneficiario.documento}}', group: 'Beneficiario' },
            { label: 'Nombre completo', token: '@{{beneficiario.nombre_completo}}', group: 'Beneficiario' },
            { label: 'Grado académico', token: '@{{beneficiario.grado}}', group: 'Beneficiario' },
            { label: 'Registro U. (R.U.)', token: '@{{beneficiario.ru}}', group: 'Beneficiario' },
            { label: 'Actividad · nombre', token: '@{{actividad.nombre}}', group: 'Actividad' },
            { label: 'Actividad · horas', token: '@{{actividad.horas}}', group: 'Actividad' },
            { label: 'Actividad · fechas', token: '@{{actividad.fechas}}', group: 'Actividad' },
            { label: 'Resolución', token: '@{{acreditacion.resolucion}}', group: 'Actividad' },
            { label: 'Certificado · tipo', token: '@{{certificado.tipo}}', group: 'Certificado' },
            { label: 'Certificado · código', token: '@{{certificado.codigo}}', group: 'Certificado' },
            { label: 'Lugar y fecha', token: '@{{certificado.lugar_fecha_emision}}', group: 'Certificado' },
            { label: 'Fecha de emisión larga', token: '@{{certificado.fecha_emision_larga}}', group: 'Certificado' },
            { label: 'Puntaje', token: '@{{certificado.puntaje}}', group: 'Certificado' },
            { label: 'Calificación', token: '@{{certificado.calificacion}}', group: 'Certificado' },
            { label: 'Vigencia', token: '@{{certificado.vigencia}}', group: 'Certificado' },
            { label: 'Fecha de vencimiento', token: '@{{certificado.fecha_vencimiento}}', group: 'Certificado' }
        ],
        shapePresets: [
            { id: 'top', label: 'Franja superior', shape: 'rectangle' },
            { id: 'bottom', label: 'Franja inferior', shape: 'rectangle' },
            { id: 'side', label: 'Franja izquierda', shape: 'rectangle' },
            { id: 'right_band', label: 'Franja derecha', shape: 'rectangle' },
            { id: 'rectangle', label: 'Rectángulo', shape: 'rectangle' },
            { id: 'rounded_rectangle', label: 'Rectángulo redondeado', shape: 'rounded_rectangle' },
            { id: 'square', label: 'Cuadrado', shape: 'square' },
            { id: 'ellipse', label: 'Elipse', shape: 'ellipse' },
            { id: 'circle', label: 'Círculo', shape: 'circle' },
            { id: 'triangle', label: 'Triángulo', shape: 'triangle' },
            { id: 'right_triangle', label: 'Triángulo rectángulo', shape: 'right_triangle' },
            { id: 'diamond', label: 'Rombo', shape: 'diamond' },
            { id: 'pentagon', label: 'Pentágono', shape: 'pentagon' },
            { id: 'hexagon', label: 'Hexágono', shape: 'hexagon' },
            { id: 'star', label: 'Estrella', shape: 'star' },
            { id: 'chevron', label: 'Chevron', shape: 'chevron' },
            { id: 'decorative_line', label: 'Línea ornamental', shape: 'line_horizontal' },
            { id: 'line_horizontal', label: 'Línea horizontal', shape: 'line_horizontal' },
            { id: 'line_vertical', label: 'Línea vertical', shape: 'line_vertical' },
            { id: 'line_diagonal_up', label: 'Línea diagonal /', shape: 'line_diagonal_up' },
            { id: 'line_diagonal_down', label: 'Línea diagonal \\', shape: 'line_diagonal_down' },
            { id: 'line_dashed', label: 'Línea discontinua', shape: 'line_dashed' },
            { id: 'arrow_up', label: 'Flecha arriba', shape: 'arrow_up' },
            { id: 'arrow_down', label: 'Flecha abajo', shape: 'arrow_down' },
            { id: 'arrow_left', label: 'Flecha izquierda', shape: 'arrow_left' },
            { id: 'arrow_right', label: 'Flecha derecha', shape: 'arrow_right' },
        ],
        description: config.description || '',
        schema: clone(config.initialSchema || {}),
        elements: clone(config.initialElements || config.initialSchema?.elements || []),
        assets: config.assets || {},
        layoutPresets: config.layoutPresets || {},
        certificateTypes: clone(config.certificateTypes || []),
        sampleTypeId: '',
        sampleIssueDate: config.sampleIssueDate || '2026-09-20',
        sampleExpirationDate: '',
        showConditionalElements: false,
        backLink: config.backUrl || config.backLink || '',
        backUrl: config.backUrl || config.backLink || '',
        previewPdfUrl: config.previewPdfUrl || '',
        saveUrl: config.saveUrl || '',
        csrfToken: config.csrfToken || '',
        baseRevision: config.initialRevision || '',
        leftTab: 'tools',
        libFilter: 'all',
        selectedId: null,
        selectedIds: [],
        snapEnabled: true,
        selectionBox: null,
        marqueeStart: null,
        ignoreCanvasClick: false,
        gestureElements: [],
        smartGuides: [],
        distanceLabel: '',
        zoom: 100,
        autoFit: true,
        showGrid: false,
        showSnapX: false,
        showSnapY: false,
        isDirty: false,
        isSaving: false,
        isAutoSaving: false,
        isRestoringDraft: true,
        isConflict: false,
        conflictRevision: '',
        isResolvingConflict: false,
        saveStatus: 'loading',
        draftReady: Promise.resolve(),
        saveSubmission: null,
        activePanel: 'canvas',
        leftPanelOpen: true,
        rightPanelOpen: true,
        viewportWidth: window.innerWidth,
        showVersionDialog: false,
        versionChangeSummary: '',
        previewNotice: '',
        isGeneratingPdf: false,
        showPdfPreview: false,
        previewPdfObjectUrl: '',
        pdfPreviewMetrics: { preparation: null, generation: null, transfer: null, display: null },
        pdfPreviewStartedAt: 0,
        pdfPreviewAssignedAt: null,
        pdfAbortController: null,
        isDragging: false,
        isResizing: false,
        activeElementId: null,
        dragStartX: 0,
        dragStartY: 0,
        initialElementX: 0,
        initialElementY: 0,
        initialElementW: 0,
        initialElementH: 0,
        undoStack: [],
        redoStack: [],
        sampleProfile: 'participant',
        sampleData: {
            beneficiaryName: 'Univ. Rodrigo Quispe Mamani',
            beneficiaryAcademicTitle: 'Univ.',
            beneficiaryDoc: 'CI: 8493021 LP',
            beneficiaryRegistrationNumber: '2026-08493021',
            beneficiaryEmail: 'rodrigo.quispe@example.edu.bo',
            activityName: 'Seminario Internacional de Inteligencia Artificial y Ciencia de Datos',
            activityHours: '40',
            activityDates: 'del 15 al 20 de septiembre de 2026',
            activityType: 'Seminario',
            location: 'Paraninfo Universitario',
            organizer: 'Vicedecanato',
            authorityName: 'Ing. Aniceto Velarde Forest',
            authorityPosition: 'Vicedecano de Facultad',
            certificateType: 'Certificado de Aprobación',
            certificateCode: 'CERT-2026-000042',
            issuePlaceDate: 'Dado en la ciudad de La Paz, a los 20 días del mes de septiembre de 2026.',
            issueDateLong: 'a los 20 días del mes de septiembre del año 2026',
            issueDate: '20 de septiembre de 2026',
            expirationDate: '20 de septiembre de 2029',
            validityType: 'years',
            score: '92.5',
            scoreLabel: '92.5/100 · Aprobado con distinción',
            resolution: '045/2026',
            institutionName: 'UNIVERSIDAD MAYOR DE SAN ANDRÉS',
            facultyName: 'FACULTAD DE TECNOLOGÍA',
            departmentName: 'VICEDECANATO',
            city: 'La Paz - Bolivia'
        },

        init() {
            if (initialized) { return; }
            initialized = true;
            destroyed = false;
            delete this.schema.elements;
            Object.entries({ primary_color: '#024966', secondary_color: '#d4af37', border_style: 'ornamental-double', font_family: 'Helvetica', text_color: '#1e293b' }).forEach(([key, value]) => {
                if (!this.schema[key]) { this.schema[key] = value; }
            });
            this.elements.forEach((element, index) => {
                element.id = element.id || `element_initial_${index}`;
                element.styles = element.styles || {};
                element.type = element.type || 'text';
                if (element.opacity === undefined || element.opacity === null) { element.opacity = 1; }
                for (const [key, value] of Object.entries({ x: 10, y: 10, width: 80, height: 8 })) {
                    if (element[key] === undefined || element[key] === null) { element[key] = value; }
                }
                for (const property of ['font_size', 'font_weight', 'font_style', 'text_color', 'text_align', 'font_family', 'line_height', 'letter_spacing', 'text_transform']) {
                    if (element[property] !== undefined && element.styles[property] === undefined) { element.styles[property] = element[property]; }
                }
            });
            if (this.certificateTypes.length) {
                this.sampleTypeId = String((this.certificateTypes.find(type => type.has_score) || this.certificateTypes[0]).id);
                this.selectSampleType();
            }
            savedState = this.serializeDocument();
            this.undoStack = [savedState];
            this.redoStack = [];
            this.isDirty = false;
            if (typeof this.$watch === 'function') {
                for (const property of ['elements', 'schema', 'name', 'category', 'description', 'orientation', 'paperFormat']) {
                    this.$watch(property, () => {
                        if (destroyed) { return; }
                        this.markDirty();
                        if (['orientation', 'paperFormat'].includes(property) && this.autoFit) { this.nextRender(() => this.fitCanvas()); }
                    });
                }
            }
            const listen = (type, callback) => {
                window.addEventListener(type, callback);
                listeners.push(() => window.removeEventListener(type, callback));
            };
            listen('pointermove', event => this.handlePointerMove(event));
            listen('pointerup', event => this.handlePointerUp(event));
            listen('mouseup', event => this.handlePointerUp(event));
            listen('pointercancel', event => this.handlePointerCancel(event));
            listen('keydown', event => this.handleKeyDown(event));
            listen('offline', () => {
                if (this.isDirty && !this.isConflict) { this.saveStatus = 'offline-pending'; }
            });
            listen('online', () => {
                if (this.isDirty && !this.isConflict) {
                    this.saveStatus = 'syncing';
                    this.scheduleAutoSave(0);
                }
            });
            listen('beforeunload', event => {
                this.refreshDirtyState();
                if (!this.isDirty || this.isSaving || allowNavigation) { return; }
                event.preventDefault();
                event.returnValue = '';
            });
            listen('resize', () => {
                this.viewportWidth = window.innerWidth;
                if (window.innerWidth >= 1024) { this.activePanel = 'canvas'; }
                if (this.autoFit) { this.fitCanvas(); }
            });
            this.nextRender(() => {
                const viewport = this.$refs?.canvasViewport;
                if (viewport && typeof ResizeObserver !== 'undefined') {
                    resizeObserver = new ResizeObserver(() => { if (!destroyed && this.autoFit) { this.fitCanvas(); } });
                    resizeObserver.observe(viewport);
                }
                if (this.autoFit) { this.fitCanvas(); }
            });
            this.draftReady = this.restoreLocalDraft();
        },

        destroy() {
            destroyed = true;
            clearTimeout(historyTimer);
            clearTimeout(autoSaveTimer);
            clearTimeout(ignoreCanvasClickTimer);
            historyTimer = null;
            autoSaveTimer = null;
            ignoreCanvasClickTimer = null;
            listeners.splice(0).forEach(remove => remove());
            resizeObserver?.disconnect();
            resizeObserver = null;
            this.pdfAbortController?.abort();
            this.releasePointer();
            this.isDragging = false;
            this.isResizing = false;
        },

        nextRender(callback) {
            if (typeof this.$nextTick === 'function') { this.$nextTick(() => { if (!destroyed) { callback(); } }); }
            else if (!destroyed) { callback(); }
        },

        get selectedElement() { return this.elements.find(element => element.id === this.selectedId) || null; },
        get selectedElements() { return this.elements.filter(element => this.selectedIds.includes(element.id)); },
        get hasOrnamentalFrameElements() {
            return this.schema.ornamental_frames_mode === 'elements' || this.elements.some(element => element.type === 'shape' && (
                ['outer', 'inner', 'corner'].includes(element.styles?.ornamental_frame_role)
            ));
        },
        get saveStatusText() {
            return ({
                loading: 'Verificando borrador local…',
                pending: 'Guardar',
                saving: 'Guardando…',
                syncing: 'Guardando…',
                saved: 'Guardado',
                'local-saved': 'Respaldo local · sincronización pendiente',
                'offline-pending': 'Sin conexión · respaldo local pendiente…',
                offline: 'Sin conexión · respaldo local disponible',
                error: 'Error · respaldo local disponible',
                'storage-error': 'No se pudo guardar el borrador local',
                conflict: 'Conflicto · borrador local conservado',
            })[this.saveStatus] || 'Cambios pendientes';
        },
        get pdfPreviewMetricsText() {
            const labels = [
                ['preparation', 'Preparación'],
                ['generation', 'Generación'],
                ['transfer', 'Transferencia'],
                ['display', 'Visualización'],
            ];
            return labels
                .filter(([key]) => Number.isFinite(this.pdfPreviewMetrics[key]))
                .map(([key, label]) => `${label}: ${Math.round(this.pdfPreviewMetrics[key])} ms`)
                .join(' · ');
        },
        get isDesktop() { return this.viewportWidth >= 1024; },
        get sortedLayers() { return [...this.elements].sort((a, b) => (b.z_index || 0) - (a.z_index || 0)); },
        get selectedPaper() { return this.paperFormats[this.paperFormat] || this.paperFormats.a4; },
        get paperFormatName() { return this.selectedPaper.name; },
        get pageWidthMm() { return this.orientation === 'portrait' ? this.selectedPaper.width_mm : this.selectedPaper.height_mm; },
        get pageHeightMm() { return this.orientation === 'portrait' ? this.selectedPaper.height_mm : this.selectedPaper.width_mm; },
        get signatureElements() { return this.elements.filter(element => this.isSignatureType(element.type)); },
        get signatureContainer() { return this.schema.page?.signature_container || null; },
        get signatureContainerStyle() {
            const container = this.signatureContainer;
            if (!container) { return ''; }
            return `left:${container.x_cm * 10 / this.pageWidthMm * 100}%;top:${container.y_cm * 10 / this.pageHeightMm * 100}%;width:${container.width_cm * 10 / this.pageWidthMm * 100}%;height:${container.height_cm * 10 / this.pageHeightMm * 100}%;`;
        },
        boxFromMm(widthMm, heightMm) { return { width: widthMm / this.pageWidthMm * 100, height: heightMm / this.pageHeightMm * 100 }; },
        get referenceMarginMm() { return clamp(Number(this.schema.page?.content_margin_mm ?? 12), 2, Math.min(this.pageWidthMm, this.pageHeightMm) / 4); },
        elementDimensionCm(element, axis) {
            const pageDimensionMm = axis === 'width' ? this.pageWidthMm : this.pageHeightMm;
            return round(Number(element?.[axis] || 0) * pageDimensionMm / 1000);
        },
        updateElementDimensionCm(element, axis, value) {
            if (!element || !['width', 'height'].includes(axis)) { return; }
            const centimeters = Number.parseFloat(value);
            if (!Number.isFinite(centimeters)) { return; }
            const pageDimensionMm = axis === 'width' ? this.pageWidthMm : this.pageHeightMm;
            const position = Number(element[axis === 'width' ? 'x' : 'y']) || 0;
            element[axis] = round(clamp(centimeters * 1000 / pageDimensionMm, 0.1 * 1000 / pageDimensionMm, 100 - position));
            element._studioGeometryManual = true;
            this.markDirty();
        },
        updateReferenceMarginMm(value) {
            const margin = Number.parseFloat(value);
            if (!Number.isFinite(margin)) { return; }
            this.schema.page = this.schema.page || {};
            this.schema.page.content_margin_mm = round(clamp(margin, 2, Math.min(this.pageWidthMm, this.pageHeightMm) / 4));
            this.markDirty();
        },
        get canvasWidth() { return this.pageWidthMm * 820 / 297; },
        get canvasHeight() { return this.pageHeightMm * 820 / 297; },
        get canvasWidthStyle() { return `${this.canvasWidth}px`; },
        get canvasHeightStyle() { return `${this.canvasHeight}px`; },
        signatureLineWidthPx(value = 0.7) {
            const points = Number(value);
            const normalizedPoints = Number.isFinite(points) ? clamp(points, 0.2, 3) : 0.7;
            return normalizedPoints * this.canvasWidth * 25.4 / (this.pageWidthMm * 72);
        },
        get stageWidthStyle() { return `${round(this.canvasWidth * this.zoom / 100)}px`; },
        get stageHeightStyle() { return `${round(this.canvasHeight * this.zoom / 100)}px`; },
        get canvasTransformStyle() { return `transform:scale(${this.zoom / 100});transform-origin:top left;`; },
        get canvasStageStyle() { return `width:${this.stageWidthStyle};height:${this.stageHeightStyle};flex-shrink:0;`; },
        get canUndo() { return this.undoStack.length > 1 || this.serializeDocument() !== this.undoStack.at(-1); },
        get canRedo() { return this.redoStack.length > 0; },
        get selectedSampleType() { return this.certificateTypes.find(type => String(type.id) === String(this.sampleTypeId)) || null; },
        get sampleSupportsScore() { return this.selectedSampleType ? Boolean(this.selectedSampleType.has_score) : true; },
        get sampleHasScore() {
            return this.sampleSupportsScore && ((this.sampleData.score !== '' && this.sampleData.score !== null && this.sampleData.score !== undefined) || Boolean(this.sampleData.scoreLabel?.trim()));
        },
        get sampleIsPassing() { return this.sampleHasScore && this.sampleData.score !== '' && this.sampleData.score !== null && Number(this.sampleData.score) >= Number(this.selectedSampleType?.min_passing_score ?? 51); },
        get sampleError() {
            if (!this.validSampleDate(this.sampleIssueDate)) { return 'Indica una fecha de emisión válida para la muestra.'; }
            if (this.sampleSupportsScore && this.sampleData.score !== '' && this.sampleData.score !== null && (!Number.isFinite(Number(this.sampleData.score)) || Number(this.sampleData.score) < 0 || Number(this.sampleData.score) > 100)) { return 'El puntaje de muestra debe estar entre 0 y 100.'; }
            if (this.sampleData.validityType === 'custom' && (!this.validSampleDate(this.sampleExpirationDate) || this.sampleExpirationDate < this.sampleIssueDate)) { return 'Indica un vencimiento igual o posterior a la fecha de emisión.'; }
            return '';
        },
        validSampleDate(value) { return /^\d{4}-\d{2}-\d{2}$/.test(value || '') && !Number.isNaN(Date.parse(`${value}T12:00:00Z`)) && new Date(`${value}T12:00:00Z`).toISOString().slice(0, 10) === value; },
        formatSampleDate(value) { return this.validSampleDate(value) ? new Date(`${value}T12:00:00Z`).toLocaleDateString('es-BO', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }) : ''; },
        selectSampleType() {
            const type = this.selectedSampleType;
            if (!type) { return; }
            this.sampleData.certificateType = type.name;
            this.sampleData.validityType = type.validity_mode || 'years';
            this.sampleData.score = type.has_score ? Math.min(100, Math.max(92.5, Number(type.min_passing_score) || 0)) : '';
            this.sampleData.scoreLabel = '';
            this.sampleExpirationDate = '';
            this.updateSampleDates();
        },
        updateSampleDates() {
            if (!this.validSampleDate(this.sampleIssueDate)) { return; }
            const issue = new Date(`${this.sampleIssueDate}T12:00:00Z`);
            this.sampleData.issueDate = this.formatSampleDate(this.sampleIssueDate);
            this.sampleData.issueDateLong = `a los ${issue.getUTCDate()} días del mes de ${issue.toLocaleDateString('es-BO', { month: 'long', timeZone: 'UTC' })} del año ${issue.getUTCFullYear()}`;
            this.sampleData.issuePlaceDate = `Dado en la ciudad de ${this.sampleData.city}, ${this.sampleData.issueDateLong}.`;
            if (this.sampleData.validityType === 'permanent') { this.sampleData.expirationDate = ''; return; }
            if (this.sampleData.validityType === 'years') {
                const expiration = new Date(issue);
                expiration.setUTCFullYear(issue.getUTCFullYear() + Number(this.selectedSampleType?.default_validity_years ?? 3));
                this.sampleExpirationDate = expiration.toISOString().slice(0, 10);
            }
            this.sampleData.expirationDate = this.formatSampleDate(this.sampleExpirationDate);
        },
        matchesVisibilityRule(element) {
            switch (element.visibility_rule || 'always') {
                case 'with_score': return this.sampleHasScore;
                case 'permanent': return this.sampleData.validityType === 'permanent';
                case 'temporary': return this.sampleData.validityType !== 'permanent';
                default: return true;
            }
        },
        isElementVisible(element) { return element.is_visible !== false && (this.showConditionalElements || this.matchesVisibilityRule(element)); },
        get allAssets() {
            const groups = Array.isArray(this.assets) ? [this.assets] : Object.values(this.assets);
            const found = new Map();
            groups.filter(Array.isArray).flat().forEach(asset => {
                const key = asset.id ?? asset.url;
                if (!found.has(key)) { found.set(key, asset); }
            });
            return [...found.values()];
        },
        get filteredAssets() {
            if (this.libFilter === 'all') { return this.allAssets; }
            return this.allAssets.filter(asset => (asset.category || asset.type || '').includes(this.libFilter));
        },
        get filteredVisualAssets() {
            return this.filteredAssets.filter(asset => this.isVisualAsset(asset));
        },

        getDocumentState() {
            const schema = clone(this.schema);
            delete schema.elements;
            return { name: this.name, category: this.category, description: this.description, orientation: this.orientation, paperFormat: this.paperFormat, schema, elements: clone(this.elements) };
        },
        serializeDocument() { return stable(this.getDocumentState()); },
        shapeGeometry(shape) {
            const geometry = {
                rectangle: { type: 'rect' }, rounded_rectangle: { type: 'rect' }, square: { type: 'rect' },
                ellipse: { type: 'ellipse' }, circle: { type: 'ellipse' },
                triangle: { type: 'polygon', points: '50,4 96,94 4,94' },
                right_triangle: { type: 'polygon', points: '4,4 96,94 4,94' },
                diamond: { type: 'polygon', points: '50,3 97,50 50,97 3,50' },
                pentagon: { type: 'polygon', points: '50,3 97,39 79,96 21,96 3,39' },
                hexagon: { type: 'polygon', points: '25,4 75,4 98,50 75,96 25,96 2,50' },
                star: { type: 'polygon', points: '50,2 61,37 98,37 68,59 79,96 50,73 21,96 32,59 2,37 39,37' },
                chevron: { type: 'polygon', points: '4,4 60,4 96,50 60,96 4,96 40,50' },
                arrow_up: { type: 'polygon', points: '50,2 94,45 69,45 69,98 31,98 31,45 6,45' },
                arrow_down: { type: 'polygon', points: '31,2 69,2 69,55 94,55 50,98 6,55 31,55' },
                arrow_left: { type: 'polygon', points: '2,50 45,6 45,31 98,31 98,69 45,69 45,94' },
                arrow_right: { type: 'polygon', points: '2,31 55,31 55,6 98,50 55,94 55,69 2,69' },
                line_horizontal: { type: 'line', x1: 4, y1: 50, x2: 96, y2: 50 },
                line_vertical: { type: 'line', x1: 50, y1: 4, x2: 50, y2: 96 },
                line_diagonal_up: { type: 'line', x1: 4, y1: 94, x2: 96, y2: 6 },
                line_diagonal_down: { type: 'line', x1: 4, y1: 6, x2: 96, y2: 94 },
                line_dashed: { type: 'line', x1: 4, y1: 50, x2: 96, y2: 50 },
            };

            return geometry[shape] || geometry.rectangle;
        },
        shapeStrokeDash(element) {
            const borderStyle = element.styles?.border_style || 'solid';

            if (borderStyle === 'dashed' || element.shape === 'line_dashed') { return '10 6'; }
            if (borderStyle === 'dotted') { return '1 6'; }

            return null;
        },
        refreshDirtyState() { this.isDirty = this.serializeDocument() !== savedState; return this.isDirty; },
        markDirty() {
            const previous = this.undoStack.length ? JSON.parse(this.undoStack.at(-1)).elements.find(element => element.id === this.selectedId) : null;
            const selected = this.selectedElement;
            if (selected && !selected.is_locked && previous && ['x', 'y', 'width', 'height'].some(key => selected[key] !== previous[key])) {
                this.boundElement(selected);
            }
            this.refreshDirtyState();
            const changed = this.serializeDocument() !== this.undoStack.at(-1);
            if (destroyed || (!changed && !this.isDirty)) { return; }
            if (changed) { this.redoStack = []; }
            allowNavigation = false;
            this.previewNotice = '';
            this.saveStatus = this.isConflict ? 'conflict' : (this.isOnline() ? 'pending' : 'offline-pending');
            this.queuePersistence();
            if (!changed || this.isDragging || this.isResizing) { return; }
            clearTimeout(historyTimer);
            historyTimer = setTimeout(() => this.pushHistoryState(), 400);
        },
        isOnline() { return window.navigator?.onLine !== false; },
        draftKey() { return `certificate-studio-v1:${this.userId}:${this.templateId}`; },
        openDraftDatabase() {
            if (!window.indexedDB) { return Promise.reject(new Error('Este navegador no permite guardar borradores sin conexión.')); }
            if (!draftDatabasePromise) {
                draftDatabasePromise = new Promise((resolve, reject) => {
                    const request = window.indexedDB.open('certificate-studio-drafts', 1);
                    request.onupgradeneeded = () => {
                        const database = request.result;
                        if (!database.objectStoreNames.contains('drafts')) {
                            database.createObjectStore('drafts', { keyPath: 'key' });
                        }
                    };
                    request.onsuccess = () => resolve(request.result);
                    request.onerror = () => reject(request.error || new Error('No se pudo abrir el almacenamiento local de borradores.'));
                    request.onblocked = () => reject(new Error('El almacenamiento local de borradores está bloqueado por otra pestaña.'));
                });
            }
            return draftDatabasePromise;
        },
        draftStoreRequest(method, value = null) {
            return this.openDraftDatabase().then(database => new Promise((resolve, reject) => {
                const transaction = database.transaction(['drafts'], method === 'get' ? 'readonly' : 'readwrite');
                const store = transaction.objectStore('drafts');
                const request = method === 'get'
                    ? store.get(this.draftKey())
                    : method === 'delete'
                        ? store.delete(this.draftKey())
                        : store.put(value);
                let result;
                request.onsuccess = () => { result = request.result; };
                request.onerror = () => reject(request.error || new Error('No se pudo leer o guardar el borrador local.'));
                transaction.oncomplete = () => resolve(result);
                transaction.onerror = () => reject(transaction.error || new Error('Falló la transacción del borrador local.'));
                transaction.onabort = () => reject(transaction.error || new Error('Se canceló la transacción del borrador local.'));
            }));
        },
        async readLocalDraft() {
            return this.draftStoreRequest('get');
        },
        async writeLocalDraft(snapshot = this.serializeDocument(), revision = this.baseRevision) {
            if (!this.isDirty || snapshot === savedState) { return true; }
            try {
                await this.draftStoreRequest('put', {
                    key: this.draftKey(),
                    document: snapshot,
                    serverDocument: this.persistedDocumentSnapshot(snapshot),
                    revision,
                    savedAt: new Date().toISOString(),
                });
                if (this.isDirty && !this.isConflict) {
                    this.saveStatus = this.isOnline() ? 'local-saved' : 'offline';
                }
                return true;
            } catch (error) {
                this.saveStatus = 'storage-error';
                this.previewNotice = error.message || 'No se pudo guardar el borrador local.';
                return false;
            }
        },
        async removeLocalDraft() {
            try {
                await this.draftStoreRequest('delete');
                return true;
            } catch (error) {
                this.saveStatus = 'storage-error';
                this.previewNotice = error.message || 'No se pudo retirar el borrador local confirmado.';
                return false;
            }
        },
        async useServerVersion() {
            if (!this.isConflict || this.isResolvingConflict) { return false; }
            this.isResolvingConflict = true;
            try {
                const removed = await this.removeLocalDraft();
                if (!removed) { return false; }
                this.conflictRevision = '';
                this.isConflict = false;
                this.isDirty = false;
                allowNavigation = true;
                window.location.reload();
                return true;
            } finally {
                this.isResolvingConflict = false;
            }
        },
        async keepLocalDraft() {
            if (!this.isConflict || this.isResolvingConflict) { return false; }
            if (!this.conflictRevision) {
                this.previewNotice = 'No se recibió la revisión actual del servidor. Recarga el diseñador antes de guardar.';
                return false;
            }
            this.isResolvingConflict = true;
            try {
                this.baseRevision = this.conflictRevision;
                this.conflictRevision = '';
                this.isConflict = false;
                this.previewNotice = '';
                allowNavigation = false;
                this.refreshDirtyState();
                if (!this.isDirty) {
                    const removed = await this.removeLocalDraft();
                    if (removed) { this.saveStatus = 'saved'; }
                    return removed;
                }
                this.saveStatus = 'pending';
                await this.writeLocalDraft(this.serializeDocument(), this.baseRevision);
                this.scheduleAutoSave(0);
                return true;
            } finally {
                this.isResolvingConflict = false;
            }
        },
        async restoreLocalDraft() {
            this.isRestoringDraft = true;
            this.saveStatus = 'loading';
            try {
                const draft = await this.readLocalDraft();
                if (!draft) {
                    this.saveStatus = 'saved';
                    return;
                }
                if (draft.serverDocument === this.persistedDocumentSnapshot(this.serializeDocument())) {
                    const removed = await this.removeLocalDraft();
                    this.saveStatus = removed ? 'saved' : 'storage-error';
                    return;
                }
                if (draft.revision !== this.baseRevision) {
                    this.isConflict = true;
                    this.conflictRevision = this.baseRevision;
                    this.restoreState(draft.document);
                    this.selectedId = null;
                    this.selectedIds = [];
                    this.saveStatus = 'conflict';
                    this.previewNotice = 'El diseño del servidor cambió desde este borrador. Se conservó la copia local para evitar sobrescribir cambios.';
                    return;
                }
                if (this.isDirty) {
                    this.isConflict = true;
                    this.conflictRevision = this.baseRevision;
                    this.saveStatus = 'conflict';
                    this.previewNotice = 'Hay cambios actuales y un borrador local pendiente. Se conservaron ambas versiones para evitar sobrescribirlas.';
                    return;
                }
                this.restoreState(draft.document);
                this.selectedId = null;
                this.selectedIds = [];
                this.saveStatus = this.isOnline() ? 'pending' : 'offline-pending';
            } catch (error) {
                this.saveStatus = 'storage-error';
                this.previewNotice = error.message || 'No se pudo recuperar el borrador local.';
            } finally {
                this.isRestoringDraft = false;
                if (this.isDirty && !this.isConflict) { this.queuePersistence(); }
            }
        },
        queuePersistence() {
            if (destroyed || this.isRestoringDraft || !this.isDirty) { return; }
            clearTimeout(autoSaveTimer);
            autoSaveTimer = null;
            if (!this.isOnline()) {
                if (!this.isConflict) { this.saveStatus = 'offline-pending'; }
                this.writeLocalDraft();
                return;
            }
            if (!this.isConflict) { this.scheduleAutoSave(1500); }
        },
        scheduleAutoSave(delay = 1100) {
            clearTimeout(autoSaveTimer);
            autoSaveTimer = setTimeout(() => {
                autoSaveTimer = null;
                this.autoSave();
            }, delay);
        },
        async autoSave() {
            if (this.isAutoSaving) {
                autoSaveRequested = true;
                return false;
            }
            if (this.isRestoringDraft || !this.isDirty || this.isConflict || this.isSaving) { return false; }
            if (this.isDragging || this.isResizing) {
                this.scheduleAutoSave(500);
                return false;
            }
            if (!this.isOnline()) {
                this.saveStatus = 'offline-pending';
                await this.writeLocalDraft();
                return false;
            }
            this.flushHistory();
            const snapshot = this.serializeDocument();
            const schema = this.buildSchemaForSubmission(JSON.parse(snapshot));
            const form = document.getElementById('studioForm');
            const returnActivity = form?.querySelector?.('[name="return_activity_id"]')?.value || null;
            const payload = {
                name: this.name,
                category: this.category,
                orientation: this.orientation,
                paper_format: this.paperFormat,
                description: this.description,
                schema_json: JSON.stringify(schema),
                expected_revision: this.baseRevision,
                autosave: true,
                create_new_version: false,
                ...(returnActivity ? { return_activity_id: returnActivity } : {}),
            };
            this.isAutoSaving = true;
            this.saveStatus = this.saveStatus === 'syncing' ? 'syncing' : 'saving';
            this.previewNotice = '';
            try {
                const response = await window.fetch(this.saveUrl, {
                    method: 'PUT',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify(payload),
                    credentials: 'same-origin',
                });
                if (response.status === 409) {
                    this.isConflict = true;
                    this.saveStatus = 'conflict';
                    const conflict = await response.json();
                    this.conflictRevision = typeof conflict.revision === 'string' && conflict.revision
                        ? conflict.revision
                        : '';
                    this.previewNotice = conflict.message || 'La plantilla cambió en el servidor. El borrador local se conservó y no se sincronizó.';
                    await this.writeLocalDraft();
                    return false;
                }
                if (!response.ok) {
                    let message = 'No fue posible sincronizar el borrador con el servidor.';
                    try {
                        const failure = await response.json();
                        message = failure.message || message;
                    } catch (error) {
                        if (error.name !== 'SyntaxError') { throw error; }
                    }
                    throw new Error(message);
                }
                const result = await response.json();
                if (typeof result.revision !== 'string' || !result.revision) {
                    throw new Error('El servidor no confirmó la revisión guardada.');
                }
                this.baseRevision = result.revision;
                savedState = snapshot;
                this.refreshDirtyState();
                if (this.serializeDocument() === snapshot) {
                    const localDraftRemoved = await this.removeLocalDraft();
                    this.saveStatus = 'saved';
                    if (!localDraftRemoved) { this.previewNotice = 'El servidor guardó los cambios; no se pudo retirar el respaldo local.'; }
                } else {
                    this.saveStatus = this.isDirty ? 'pending' : 'saved';
                    if (this.isDirty) { this.queuePersistence(); }
                }
                return true;
            } catch (error) {
                const failureMessage = error.message || 'No fue posible guardar los cambios.';
                await this.writeLocalDraft();
                this.saveStatus = this.isOnline() ? 'error' : 'offline';
                this.previewNotice = failureMessage;
                return false;
            } finally {
                this.isAutoSaving = false;
                if (autoSaveRequested) {
                    autoSaveRequested = false;
                    this.refreshDirtyState();
                    if (this.isDirty && !this.isConflict && !this.isRestoringDraft) { this.scheduleAutoSave(0); }
                }
            }
        },
        flushHistory() {
            clearTimeout(historyTimer);
            historyTimer = null;
            this.pushHistoryState();
        },
        pushHistoryState() {
            clearTimeout(historyTimer);
            historyTimer = null;
            const snapshot = this.serializeDocument();
            const changed = snapshot !== this.undoStack.at(-1);
            if (changed) {
                this.undoStack.push(snapshot);
                if (this.undoStack.length > 60) { this.undoStack.shift(); }
                this.redoStack = [];
            }
            this.refreshDirtyState();
        },
        restoreState(snapshot) {
            const state = JSON.parse(snapshot);
            for (const property of ['name', 'category', 'description', 'orientation', 'paperFormat', 'schema', 'elements']) { this[property] = state[property]; }
            if (!this.selectedElement) { this.selectedId = null; }
            this.refreshDirtyState();
            if (this.isDirty) { this.queuePersistence(); }
            if (this.autoFit) { this.nextRender(() => this.fitCanvas()); }
        },
        confirmAutoAdaptLayout() {
            if (!window.confirm('Autoajustar redistribuirá los elementos agregados y desbloqueados. ¿Desea continuar?')) {
                return false;
            }
            this.autoAdaptLayout();
            return true;
        },
        undo() {
            this.flushHistory();
            if (this.undoStack.length <= 1) { return; }
            this.redoStack.push(this.undoStack.pop());
            this.restoreState(this.undoStack.at(-1));
        },
        redo() {
            this.flushHistory();
            if (!this.redoStack.length) { return; }
            const next = this.redoStack.pop();
            this.undoStack.push(next);
            this.restoreState(next);
        },
        commitChange(change) {
            this.flushHistory();
            const previous = this.serializeDocument();
            change();
            this.pushHistoryState();
            if (this.serializeDocument() !== previous) { this.markDirty(); }
        },

        isTextType(type) { return ['header_title', 'header_subtitle', 'certificate_type', 'beneficiary_name', 'beneficiary_document', 'body_text', 'activity_dates', 'metadata_code', 'text'].includes(type); },
        isBeneficiaryNameElement(element) {
            if (!element) { return false; }
            return element.type === 'beneficiary_name' || element.data_field === 'beneficiary_name'
                || /^@?\{\{\s*beneficiario\.nombre\s*\}\}$/u.test(String(element.content || '').trim());
        },
        containsAcademicHours(element) { return this.isTextType(element?.type) && String(element?.content || '').includes('@{{actividad.horas}}'); },
        isImageType(type) { return ['logo', 'watermark', 'stamp', 'image', 'background'].includes(type); },
        isQrType(type) { return ['qr', 'qr_code'].includes(type); },
        qrSizeMm(element = this.selectedElement) {
            if (!element || !this.isQrType(element.type)) { return 0; }
            return Math.round(Math.min(Number(element.width) * this.pageWidthMm / 100, Number(element.height) * this.pageHeightMm / 100 * .7) * 10) / 10;
        },
        qrDimensions(sizeMm) {
            return { width: sizeMm / this.pageWidthMm * 100, height: sizeMm / .7 / this.pageHeightMm * 100 };
        },
        resizeQr(sizeMm) {
            const element = this.selectedElement;
            if (!element || !this.isQrType(element.type) || element.is_locked || this.isSaving || sizeMm === '' || !Number.isFinite(Number(sizeMm))) { return; }
            const dimensions = this.qrDimensions(clamp(Number(sizeMm), 20, 60));
            const centerX = Number(element.x) + Number(element.width) / 2;
            const centerY = Number(element.y) + Number(element.height) / 2;
            Object.assign(element, dimensions, { x: centerX - dimensions.width / 2, y: centerY - dimensions.height / 2 });
            this.boundElement(element);
            this.markDirty();
        },
        isSignatureType(type) { return ['signature', 'signature_block'].includes(type); },
        signatureColumns(count = this.signatureElements.length) {
            if (count <= 3) { return Math.max(1, count); }
            return 2;
        },
        defaultSignatureContainer() {
            const margin = this.referenceMarginMm / 10;
            const signatureCount = this.signatureElements.length;
            const widthRatio = signatureCount <= 1 ? 0.55 : (signatureCount === 2 || signatureCount === 4 ? 0.78 : 0.9);
            const width = Math.max(4, Math.min(this.pageWidthMm / 10 - margin * 2, this.pageWidthMm / 10 * widthRatio));
            const columns = this.signatureColumns();
            const rows = Math.ceil(Math.max(1, this.signatureElements.length) / columns);
            const height = Math.min(this.pageHeightMm / 10 - margin * 2, Math.max(2, rows * 3.5 + (rows - 1) * 0.5));
            const lineWidths = this.signatureElements.map(element => Number(element.styles?.signature_line_width)).filter(Number.isFinite);
            return {
                x_cm: round((this.pageWidthMm / 10 - width) / 2),
                y_cm: round(this.pageHeightMm / 10 - margin - height),
                width_cm: round(width), height_cm: round(height), gap_cm: signatureCount === 1 ? 0 : (signatureCount === 3 ? 0.4 : 0.6),
                line_width_percent: lineWidths.length ? round(lineWidths.reduce((sum, value) => sum + value, 0) / lineWidths.length) : 88,
                position: 'center', content_alignment: 'center',
            };
        },
        ensureSignatureContainer() {
            this.schema.page = this.schema.page || {};
            this.schema.page.signature_container = {
                ...this.defaultSignatureContainer(),
                ...(this.schema.page.signature_container || {}),
            };
            return this.schema.page.signature_container;
        },
        signatureTextLines(value, fontSize, widthMm) {
            const charactersPerLine = Math.max(8, Math.floor(widthMm / Math.max(1.2, fontSize * 0.18)));
            return String(value || '').split(/\r?\n/).reduce((count, line) => count + Math.max(1, Math.ceil(line.length / charactersPerLine)), 0);
        },
        signatureRequiredHeightMm(element, widthMm) {
            const styles = element.styles || {};
            const manual = this.isManualSignature(element);
            const nameSize = Number(styles.signature_name_size || styles.font_size || 11.5);
            const titleSize = Number(styles.signature_title_size || 9.5);
            const name = manual ? (element.content || '') : (element.authority_name || element.content || element.name || '');
            const title = manual ? (element.subtitle || '') : (element.authority_title || element.subtitle || element.position || '');
            const nameHeight = this.signatureTextLines(name, nameSize, widthMm) * nameSize * 0.43;
            const titleHeight = this.signatureTextLines(title, titleSize, widthMm) * titleSize * 0.43;
            const imageHeight = manual ? 0 : Math.max(7, Number(element.height) * this.pageHeightMm / 100 * 0.36);
            const institutionHeight = manual ? 0 : 3.5;
            const labelHeight = nameHeight + titleHeight + institutionHeight + 5;
            return manual ? labelHeight : Math.max(nameHeight / 0.25, (labelHeight + imageHeight) / 0.64);
        },
        fitSignatureBlock({ commit = true, preservePosition = false, recalculateDimensions = false } = {}) {
            const signatures = this.signatureElements;
            if (!signatures.length) { this.previewNotice = 'Agrega al menos una firma para ajustar el bloque.'; return; }
            const apply = () => {
                this.previewNotice = '';
                const container = this.ensureSignatureContainer();
                const marginCm = this.referenceMarginMm / 10;
                const pageWidthCm = this.pageWidthMm / 10;
                const pageHeightCm = this.pageHeightMm / 10;
                const columns = this.signatureColumns(signatures.length);
                const rows = Math.ceil(signatures.length / columns);
                const maxWidth = Math.max(4, pageWidthCm - marginCm * 2);
                const maxHeight = Math.max(4, pageHeightCm - marginCm * 2);
                const autoDimensions = this.defaultSignatureContainer();
                container.width_cm = clamp(recalculateDimensions ? autoDimensions.width_cm : (Number(container.width_cm) || autoDimensions.width_cm), 4, maxWidth);
                container.height_cm = clamp(Number(container.height_cm) || autoDimensions.height_cm, 2, maxHeight);
                container.gap_cm = clamp(recalculateDimensions ? autoDimensions.gap_cm : (Number(container.gap_cm) || 0), 0, Math.min(container.width_cm / Math.max(2, columns * 2), 3));

                const widthMm = container.width_cm * 10;
                const gapMm = container.gap_cm * 10;
                const cellWidthMm = Math.max(5, (widthMm - gapMm * (columns - 1)) / columns);
                const rowHeights = Array.from({ length: rows }, (_, row) => Math.max(...signatures.slice(row * columns, (row + 1) * columns).map(element => this.signatureRequiredHeightMm(element, cellWidthMm))));
                const neededHeightMm = rowHeights.reduce((sum, height) => sum + height, 0) + gapMm * (rows - 1);
                container.height_cm = clamp(recalculateDimensions ? neededHeightMm / 10 : Math.max(container.height_cm, neededHeightMm / 10), 2, maxHeight);
                if (!preservePosition && container.position !== 'custom') {
                    container.x_cm = container.position === 'left' ? marginCm : container.position === 'right' ? pageWidthCm - marginCm - container.width_cm : (pageWidthCm - container.width_cm) / 2;
                    container.y_cm = pageHeightCm - marginCm - container.height_cm;
                }
                container.x_cm = clamp(Number(container.x_cm) || marginCm, marginCm, pageWidthCm - marginCm - container.width_cm);
                container.y_cm = clamp(Number(container.y_cm) || marginCm, marginCm, pageHeightCm - marginCm - container.height_cm);
                if (neededHeightMm > maxHeight * 10) { this.previewNotice = 'El contenido de las firmas supera el alto imprimible disponible; reduce el texto o el tamaño de letra.'; }
                const availableHeightMm = container.height_cm * 10;
                const verticalScale = Math.min(1, availableHeightMm / Math.max(1, neededHeightMm));
                const verticalGapMm = rows > 1 ? gapMm * verticalScale : 0;
                const slots = [];
                let rowY = container.y_cm * 10;
                for (let row = 0; row < rows; row++) {
                    const rowHeight = rowHeights[row] * verticalScale;
                    for (let column = 0; column < columns; column++) {
                        const index = row * columns + column;
                        if (index >= signatures.length) { break; }
                        const rowCount = Math.min(columns, signatures.length - row * columns);
                        const rowWidth = rowCount * cellWidthMm + Math.max(0, rowCount - 1) * gapMm;
                        const rowAlignment = rowCount < columns ? 'center' : container.content_alignment;
                        const rowOffset = rowAlignment === 'center' ? (widthMm - rowWidth) / 2 : rowAlignment === 'end' ? widthMm - rowWidth : 0;
                        const slotX = container.x_cm * 10 + rowOffset + column * (cellWidthMm + gapMm);
                        slots.push({ x: slotX, y: rowY, width: cellWidthMm, height: rowHeight });
                    }
                    rowY += rowHeight + verticalGapMm;
                }

                const locked = signatures.filter(element => element.is_locked);
                const assigned = new Set();
                const lockedBoxes = locked.map(element => ({
                    x: Number(element.x) * this.pageWidthMm / 100,
                    y: Number(element.y) * this.pageHeightMm / 100,
                    width: Number(element.width) * this.pageWidthMm / 100,
                    height: Number(element.height) * this.pageHeightMm / 100,
                }));
                const placedBoxes = [...lockedBoxes];
                const overlaps = (first, second) => first.x < second.x + second.width
                    && first.x + first.width > second.x
                    && first.y < second.y + second.height
                    && first.y + first.height > second.y;
                locked.forEach(element => {
                    const centerX = (Number(element.x) + Number(element.width) / 2) * this.pageWidthMm / 100;
                    const centerY = (Number(element.y) + Number(element.height) / 2) * this.pageHeightMm / 100;
                    const nearest = slots.map((slot, index) => ({ index, distance: (slot.x + slot.width / 2 - centerX) ** 2 + (slot.y + slot.height / 2 - centerY) ** 2 })).sort((a, b) => a.distance - b.distance).find(slot => !assigned.has(slot.index));
                    if (nearest) { assigned.add(nearest.index); }
                });
                const availableSlots = slots.map((slot, index) => ({ slot, index })).filter(item => !assigned.has(item.index));
                let couldNotPlace = false;
                signatures.filter(element => !element.is_locked).forEach(element => {
                    const elementWidthMm = recalculateDimensions
                        ? null
                        : Number(element.width) * this.pageWidthMm / 100;
                    const elementHeightMm = recalculateDimensions
                        ? null
                        : Number(element.height) * this.pageHeightMm / 100;
                    const available = availableSlots.find(({ slot }) => {
                        const width = elementWidthMm ?? slot.width;
                        const height = elementHeightMm ?? slot.height;
                        const candidate = {
                            x: slot.x + (slot.width - width) / 2,
                            y: slot.y + (slot.height - height) / 2,
                            width,
                            height,
                        };
                        return candidate.x >= marginCm * 10 - 0.01
                            && candidate.y >= marginCm * 10 - 0.01
                            && candidate.x + candidate.width <= this.pageWidthMm - marginCm * 10 + 0.01
                            && candidate.y + candidate.height <= this.pageHeightMm - marginCm * 10 + 0.01
                            && !placedBoxes.some(box => overlaps(candidate, box));
                    });
                    if (!available) { couldNotPlace = true; return; }
                    const { slot, index } = available;
                    assigned.add(index);
                    availableSlots.splice(availableSlots.indexOf(available), 1);
                    const width = elementWidthMm ?? slot.width;
                    const height = elementHeightMm ?? slot.height;
                    const placed = {
                        x: slot.x + (slot.width - width) / 2,
                        y: slot.y + (slot.height - height) / 2,
                        width,
                        height,
                    };
                    element.x = round(placed.x / this.pageWidthMm * 100);
                    element.y = round(placed.y / this.pageHeightMm * 100);
                    if (recalculateDimensions) {
                        element.width = round(slot.width / this.pageWidthMm * 100);
                        element.height = round(slot.height / this.pageHeightMm * 100);
                    }
                    placedBoxes.push(placed);
                });
                if (couldNotPlace) { this.previewNotice = 'No hay espacio suficiente para acomodar las firmas sin mover o superponer las bloqueadas.'; }
                else if (locked.length && !this.previewNotice) { this.previewNotice = 'Las firmas bloqueadas conservaron su posición; se ajustaron las demás.'; }
            };
            if (commit) { this.commitChange(apply); } else { apply(); this.markDirty(); }
        },
        scheduleSignatureBlockFit() {
            clearTimeout(signatureLayoutTimer);
            signatureLayoutTimer = setTimeout(() => this.fitSignatureBlock({ commit: false, preservePosition: true }), 180);
        },
        setSignatureLineWidth(value) {
            const container = this.ensureSignatureContainer();
            const lineWidth = clamp(Number.parseFloat(value), 20, 100);
            container.line_width_percent = lineWidth;
            this.signatureElements.forEach(element => {
                element.styles = element.styles || {};
                element.styles.signature_line_width = lineWidth;
            });
            this.markDirty();
        },
        setSignatureContainerOption(key, value) {
            const container = this.ensureSignatureContainer();
            if (['position', 'content_alignment'].includes(key)) { container[key] = value; }
            else { container[key] = Number.parseFloat(value); }
            this.fitSignatureBlock({ commit: false, preservePosition: !(key === 'position' || (key === 'width_cm' && container.position !== 'custom')) });
        },
        beginSignatureContainerDrag(event) {
            if (event.isPrimary === false || event.button !== 0 || this.isDragging || this.isResizing) { return; }
            const container = this.ensureSignatureContainer();
            const movableSignatures = this.signatureElements.filter(element => !element.is_locked);
            if (!movableSignatures.length) { this.previewNotice = 'Las firmas están bloqueadas y no se pueden mover en conjunto.'; return; }
            this.flushHistory();
            gestureState = this.serializeDocument();
            gestureRedo = [...this.redoStack];
            signatureGroupStart = movableSignatures.map(element => ({ id: element.id, x: element.x, y: element.y }));
            this.dragStartX = event.clientX;
            this.dragStartY = event.clientY;
            this.initialElementX = container.x_cm;
            this.initialElementY = container.y_cm;
            this.isDragging = true;
            this.activeElementId = '__signature_group__';
            pointerId = event.pointerId ?? null;
            pointerTarget = event.currentTarget || event.target;
            if (pointerId !== null && pointerTarget?.setPointerCapture) { pointerTarget.setPointerCapture(pointerId); }
            event.preventDefault();
        },
        isManualSignature(element) { return element?.type === 'signature_block' && element.manual_signature === true; },
        tokenSegments(value) {
            const segments = [];
            const expression = /\{\{[^{}]+\}\}/g;
            const text = String(value || '');
            let lastIndex = 0;
            let match;
            while ((match = expression.exec(text)) !== null) {
                if (match.index > lastIndex) { segments.push({ type: 'text', value: text.slice(lastIndex, match.index) }); }
                segments.push({ type: 'variable', value: match[0] });
                lastIndex = expression.lastIndex;
            }
            if (lastIndex < text.length) { segments.push({ type: 'text', value: text.slice(lastIndex) }); }
            return segments;
        },
        renderTokenEditor() {
            const editor = this.$refs?.tokenEditor;
            const element = this.selectedElement;
            if (!editor || !element || !this.isTextType(element.type)) { return; }
            if (this.serializeTokenEditor(editor) === String(element.content || '')) { return; }
            editor.replaceChildren();
            for (const segment of this.tokenSegments(element.content)) {
                if (segment.type === 'text') { editor.append(document.createTextNode(segment.value)); continue; }
                const token = document.createElement('span');
                token.dataset.templateToken = segment.value;
                token.contentEditable = 'false';
                token.className = 'mx-0.5 inline-flex rounded-md border border-violet-200 bg-violet-100 px-1.5 py-0.5 align-baseline font-mono text-[0.9em] font-semibold text-violet-800';
                token.textContent = segment.value;
                editor.append(token);
            }
        },
        serializeTokenEditor(editor) {
            const serializeNode = node => {
                if (node.nodeType === 3) { return node.nodeValue || ''; }
                if (node.nodeType !== 1) { return ''; }
                if (node.dataset?.templateToken) { return node.dataset.templateToken; }
                if (node.tagName === 'BR') { return '\n'; }
                const content = Array.from(node.childNodes).map(serializeNode).join('');
                return ['DIV', 'P'].includes(node.tagName) ? content + '\n' : content;
            };
            const children = Array.from(editor?.childNodes || []);
            const content = children.map(serializeNode).join('');
            return ['DIV', 'P'].includes(children.at(-1)?.tagName) && content.endsWith('\n') ? content.slice(0, -1) : content;
        },
        syncTokenEditor() {
            const element = this.selectedElement;
            const editor = this.$refs?.tokenEditor;
            if (!element || !editor || element.is_locked) { return; }
            element.content = this.serializeTokenEditor(editor);
            this.markDirty();
        },
        protectTemplateTokens(event) {
            if (!event.inputType) { return; }
            const editor = this.$refs?.tokenEditor;
            const selection = window.getSelection?.();
            if (!editor || !selection?.rangeCount) { return; }
            const range = selection.getRangeAt(0);
            const tokens = editor.querySelectorAll('[data-template-token]');
            if (!range.collapsed) {
                if (Array.from(tokens).some(token => range.intersectsNode(token)) && /^(delete|insert|replace)/i.test(event.inputType)) { event.preventDefault(); }
                return;
            }
            if (!event.inputType.startsWith('delete')) { return; }
            for (const token of tokens) {
                const tokenRange = document.createRange();
                tokenRange.selectNode(token);
                const boundary = event.inputType.toLowerCase().includes('backward')
                    ? [tokenRange.endContainer, tokenRange.endOffset]
                    : [tokenRange.startContainer, tokenRange.startOffset];
                const point = document.createRange();
                point.setStart(range.startContainer, range.startOffset);
                point.collapse(true);
                const edge = document.createRange();
                edge.setStart(boundary[0], boundary[1]);
                edge.collapse(true);
                if (point.compareBoundaryPoints(Range.START_TO_START, edge) === 0) { event.preventDefault(); return; }
            }
        },
        isLineType(type) { return ['divider', 'decorative_line', 'line'].includes(type); },
        isShapeType(type) { return ['shape', 'band', 'rectangle', 'ellipse'].includes(type); },
        fittedFontSize(element) {
            const styles = element.styles || {};
            let size = Number(styles.font_size || element.font_size || 12);
            if (styles.fit_text === false) { return size; }
            const minimum = Math.min(size, Number(styles.min_font_size || Math.max(8, size * .72)));
            const width = this.canvasWidth * Number(element.width || 80) / 100;
            const height = this.canvasHeight * Number(element.height || 8) / 100;
            const resolved = this.interpolateText(element.content || '');
            const text = styles.text_transform === 'uppercase' ? resolved.toLocaleUpperCase('es') : resolved;
            const context = typeof document.createElement === 'function' ? document.createElement('canvas').getContext('2d') : null;
            const measure = value => {
                if (!context) { return value.length * size * .55; }
                context.font = `${styles.font_style || 'normal'} ${styles.font_weight || 'normal'} ${size}px "${styles.font_family || this.schema.font_family || 'serif'}"`;
                return context.measureText(value).width + Math.max(0, value.length - 1) * Number(styles.letter_spacing || 0);
            };
            do {
                let lines = 0;
                for (const paragraph of text.split(/\r?\n/)) {
                    let line = '';
                    for (const word of paragraph.trim().split(/\s+/)) {
                        const candidate = line ? line + ' ' + word : word;
                        if (line && measure(candidate) > width) { lines++; line = word; } else { line = candidate; }
                    }
                    lines += Math.max(1, Math.ceil(measure(line) / Math.max(1, width)));
                }
                if (lines * size * 1.17 * Number(styles.line_height || 1.3) <= height || size <= minimum) { return Math.round(size * 100) / 100; }
                size = Math.max(minimum, size - .5);
            } while (true);
        },
        getElementIcon(type) {
            return ({ header_title: 'landmark', header_subtitle: 'building-2', certificate_type: 'scroll-text', beneficiary_name: 'user-round', beneficiary_document: 'id-card', body_text: 'file-pen-line', activity_dates: 'calendar-days', metadata_code: 'hash', text: 'letter-text', logo: 'shield-check', signature: 'pencil-line', signature_block: 'pencil-line', stamp: 'circle', watermark: 'droplet', qr: 'qr-code', qr_code: 'qr-code', divider: 'minus', decorative_line: 'minus' })[type] || 'package';
        },
        resolveAssetUrl(element) {
            const asset = this.allAssets.find(item => (element.asset_id && String(item.id) === String(element.asset_id))
                || (element.asset_path && item.file_path === element.asset_path));
            if (asset?.url) { return this.localAssetUrl(asset.url); }
            if (element.asset_url) { return this.localAssetUrl(element.asset_url); }
            if (element.asset_base64) { return element.asset_base64; }
            if (element.asset_path) {
                return this.localAssetUrl(element.asset_path);
            }
            return '';
        },
        localAssetUrl(value) {
            if (/^data:/i.test(value)) { return value; }
            try {
                if (value.startsWith('/') && !value.startsWith('//')) { return value; }
                const source = /^(?:assets|storage)\//i.test(value) ? `/${value}` : value;
                const currentOrigin = window.location?.origin || 'http://localhost';
                const url = new URL(source, window.location?.href || `${currentOrigin}/`);
                return url.origin === currentOrigin ? url.href : `${url.pathname}${url.search}${url.hash}`;
            } catch (error) {
                return '';
            }
        },

        sampleBeneficiaryNameParts() {
            const title = String(this.sampleData.beneficiaryAcademicTitle || '');
            const displayName = String(this.sampleData.beneficiaryName || '');
            const prefix = title && displayName.toLocaleLowerCase().startsWith(`${title.toLocaleLowerCase()} `) ? title : '';
            return { fullName: prefix ? displayName.slice(prefix.length).trim() : displayName, title };
        },
        interpolateText(text, element = null) {
            if (!text) { return ''; }
            const sample = this.sampleData;
            const beneficiaryName = this.sampleBeneficiaryNameParts();
            const modality = sample.certificateType.replace(/^Certificado de\s+/i, '');
            const participantRole = ({ asistencia: 'Asistente', 'aprobación': 'Aprobante', aprobacion: 'Aprobante', 'disertante / ponente': 'Disertante / Ponente', organizador: 'Organizador' })[modality.toLowerCase()] || modality;
            const permanent = sample.validityType === 'permanent';
            const values = {
                'beneficiario.nombre': this.isBeneficiaryNameElement(element) && element.include_academic_title === false ? beneficiaryName.fullName : sample.beneficiaryName,
                'beneficiario.nombre_completo': beneficiaryName.fullName, 'beneficiario.grado': beneficiaryName.title,
                'beneficiario.documento': sample.beneficiaryDoc, 'beneficiario.ru': sample.beneficiaryRegistrationNumber, 'beneficiario.email': sample.beneficiaryEmail,
                'actividad.nombre': sample.activityName, 'actividad.horas': sample.activityHours, 'actividad.fechas': sample.activityDates,
                'actividad.tipo': sample.activityType, 'actividad.lugar': sample.location, 'actividad.organizador': sample.organizer,
                'actividad.autoridad': sample.authorityName, 'actividad.resolucion': sample.resolution,
                'certificado.tipo': sample.certificateType, 'certificado.modalidad': modality, 'participante.rol': participantRole,
                'certificado.codigo': sample.certificateCode, 'certificado.lugar_fecha_emision': sample.issuePlaceDate,
                'certificado.fecha_emision_larga': sample.issueDateLong, 'certificado.fecha_emision': sample.issueDate,
                'certificado.fecha_vencimiento': permanent ? '' : sample.expirationDate,
                'certificado.puntaje': this.sampleSupportsScore ? (sample.score !== '' && sample.score !== null && sample.score !== undefined ? sample.score : (sample.scoreLabel || '')) : '',
                'certificado.calificacion': this.sampleSupportsScore ? (sample.scoreLabel || (sample.score !== '' && sample.score !== null ? `${sample.score} pts` : '')) : '',
                'certificado.mencion': this.sampleSupportsScore ? (sample.scoreLabel || '') : '',
                'certificado.vigencia': permanent ? 'Vigencia Permanente / No expira' : (sample.expirationDate ? `Válido hasta el ${sample.expirationDate}` : 'Vigencia temporal'),
                'certificado.vigencia_corta': permanent ? 'PERMANENTE' : (sample.expirationDate ? `Hasta ${sample.expirationDate}` : 'Temporal'),
                'acreditacion.resolucion': `Acreditado bajo ${sample.resolution}`,
                'institucion.nombre': sample.institutionName, 'facultad.nombre': sample.facultyName, 'vicedecanato.nombre': sample.departmentName,
                'autoridad.nombre': sample.authorityName, 'autoridad.cargo': sample.authorityPosition, 'institucion.ciudad': sample.city
            };
            return String(text).replace(/@?\{\{\s*([^{}]+?)\s*\}\}/g, (match, key) => Object.hasOwn(values, key) ? String(values[key] ?? '') : match);
        },
        updateSampleProfile() {
            const profiles = {
                participant: ['Univ. Rodrigo Quispe Mamani', 'CI: 8493021 LP', 'Certificado de Aprobación', 'years', '92.5', '92.5/100 · Aprobado con distinción'],
                speaker: ['Dr. Alejandro Morales Ramos', 'CI: 4729103 SC', 'Certificado de Disertante / Ponente', 'permanent', '', ''],
                organizer: ['Lic. Carmen Vargas Luna', 'CI: 3892019 LP', 'Certificado de Organizador', 'years', '', ''],
                honor: ['Univ. Valeria Torrico Siles', 'CI: 9201834 CB', 'Certificado de Reconocimiento', 'permanent', '100', '100/100 · Excelencia académica']
            };
            const profile = profiles[this.sampleProfile] || profiles.participant;
            [this.sampleData.beneficiaryName, this.sampleData.beneficiaryDoc, this.sampleData.certificateType, this.sampleData.validityType, this.sampleData.score, this.sampleData.scoreLabel] = profile;
            this.sampleData.beneficiaryAcademicTitle = profile[0].match(/^(Univ\.|Dr\.|Dra\.|Lic\.|Ing\.)\s+/u)?.[1] || '';
            if (this.certificateTypes.length) {
                const code = { participant: 'aprobacion', speaker: 'disertante', organizer: 'organizador', honor: 'reconocimiento' }[this.sampleProfile];
                const type = this.certificateTypes.find(item => item.code === code);
                if (type) { this.sampleTypeId = String(type.id); }
                this.selectSampleType();
            }
        },

        selectElement(id, event = null) {
            if (!id) { this.selectedId = null; this.selectedIds = []; return; }
            if (event?.ctrlKey || event?.metaKey || event?.shiftKey) {
                this.selectedIds = this.selectedIds.includes(id) ? this.selectedIds.filter(item => item !== id) : [...this.selectedIds, id];
                this.selectedId = this.selectedIds.at(-1) || null;
                return;
            }
            this.selectedId = id;
            this.selectedIds = [id];
        },
        handleCanvasClick() {
            if (this.ignoreCanvasClick) {
                this.ignoreCanvasClick = false;
                clearTimeout(ignoreCanvasClickTimer);
                ignoreCanvasClickTimer = null;
                return;
            }
            this.selectElement(null);
        },
        toggleLeftPanel() {
            if (window.innerWidth < 1024) { this.activePanel = this.activePanel === 'tools' ? 'canvas' : 'tools'; }
            else { this.leftPanelOpen = !this.leftPanelOpen; }
            this.nextRender(() => { if (this.autoFit) { this.fitCanvas(); } });
        },
        toggleRightPanel() {
            if (window.innerWidth < 1024) { this.activePanel = this.activePanel === 'inspector' ? 'canvas' : 'inspector'; }
            else { this.rightPanelOpen = !this.rightPanelOpen; }
            this.nextRender(() => { if (this.autoFit) { this.fitCanvas(); } });
        },
        closePanels() { this.activePanel = 'canvas'; },
        openInspector() { if (window.innerWidth < 1024) { this.activePanel = 'inspector'; } else { this.rightPanelOpen = true; } },
        focusSignatureAuthorityName(element) {
            if (!element || element.is_locked || !this.isManualSignature(element)) { return; }
            this.selectElement(element.id);
            this.openInspector();
            this.$nextTick(() => {
                const input = this.$refs?.signatureAuthorityNameInput;
                if (!input || this.selectedId !== element.id) { return; }
                input.scrollIntoView({ behavior: 'smooth', block: 'center' });
                input.focus();
                input.select();
            });
        },
        focusTextContent(id) {
            const element = this.elements.find(item => item.id === id);
            if (this.isManualSignature(element) && !element.is_locked) {
                this.focusSignatureAuthorityName(element);
                return;
            }
            this.selectElement(id);
            this.openInspector();
            if (!element || element.is_locked || !this.isTextType(element.type)) { return; }

            this.nextRender(() => {
                const editor = this.$refs?.tokenEditor;
                if (!editor || this.selectedId !== id) { return; }
                editor.scrollIntoView({ behavior: 'smooth', block: 'center' });
                editor.focus({ preventScroll: true });
                const highlightClasses = ['ring-2', 'ring-brand', 'ring-offset-2', 'border-brand'];
                editor.classList.add(...highlightClasses);
                window.setTimeout(() => editor.classList.remove(...highlightClasses), 1100);
            });
        },
        fitCanvas() {
            const viewport = this.$refs?.canvasViewport;
            if (!viewport) { return; }
            const rect = viewport.getBoundingClientRect();
            const style = typeof window.getComputedStyle === 'function' ? window.getComputedStyle(viewport) : {};
            const horizontalPadding = (parseFloat(style.paddingLeft) || 0) + (parseFloat(style.paddingRight) || 0);
            const verticalPadding = (parseFloat(style.paddingTop) || 0) + (parseFloat(style.paddingBottom) || 0);
            const width = (viewport.clientWidth || rect.width) - horizontalPadding;
            const height = (viewport.clientHeight || rect.height) - verticalPadding;
            if (width <= 0 || height <= 0) { return; }
            this.autoFit = true;
            this.zoom = clamp(Math.floor(Math.min(width / this.canvasWidth, height / this.canvasHeight) * 100), 20, 200);
        },
        setZoom(value) { this.autoFit = false; this.zoom = clamp(value, 20, 200); },

        boundElement(element) {
            element.width = round(clamp(element.width, 0.1, 100));
            element.height = round(clamp(element.height, 0.1, 100));
            element.x = round(clamp(element.x, 0, 100 - element.width));
            element.y = round(clamp(element.y, 0, 100 - element.height));
        },
        startDrag(event, id) { this.beginPointer(event, id, false); },
        startMarquee(event) {
            if (event.button !== 0 || this.isSaving || event.isPrimary === false) { return; }
            const sheet = document.getElementById('certificateCanvasSheet');
            const rect = sheet?.getBoundingClientRect();
            if (!rect?.width || !rect?.height) { return; }
            const x = (event.clientX - rect.left) / rect.width * 100;
            const y = (event.clientY - rect.top) / rect.height * 100;
            this.marqueeStart = { x, y, clientX: event.clientX, clientY: event.clientY, rect, moved: false };
            this.selectionBox = { left: x, top: y, width: 0, height: 0 };
            pointerId = event.pointerId ?? null;
            pointerTarget = event.currentTarget || event.target;
            if (pointerId !== null && typeof pointerTarget?.setPointerCapture === 'function') {
                try { pointerTarget.setPointerCapture(pointerId); } catch (error) { pointerTarget = null; }
            }
            event.preventDefault();
        },
        startResize(event, id) { this.beginPointer(event, id, true); },
        beginPointer(event, id, resize) {
            const element = this.elements.find(item => item.id === id);
            if (!element || element.is_locked || this.isSaving || event.isPrimary === false || (event.button !== undefined && event.button !== 0) || this.isDragging || this.isResizing) { return; }
            this.flushHistory();
            if (!this.selectedIds.includes(id)) { this.selectElement(id, event); }
            this.activeElementId = id;
            this.gestureElements = (this.selectedIds.length > 1 ? this.selectedElements : [element]).filter(item => !item.is_locked).map(item => ({ id: item.id, x: Number(item.x), y: Number(item.y), width: Number(item.width), height: Number(item.height) }));
            gestureState = this.serializeDocument();
            gestureRedo = [...this.redoStack];
            this.dragStartX = event.clientX;
            this.dragStartY = event.clientY;
            this.initialElementX = Number(element.x) || 0;
            this.initialElementY = Number(element.y) || 0;
            this.initialElementW = Number(element.width) || 1;
            this.initialElementH = Number(element.height) || 1;
            this.isDragging = !resize;
            this.isResizing = resize;
            pointerId = event.pointerId ?? null;
            pointerTarget = event.currentTarget || event.target;
            if (pointerId !== null && typeof pointerTarget?.setPointerCapture === 'function') {
                try { pointerTarget.setPointerCapture(pointerId); } catch (error) { pointerTarget = null; }
            }
            if (resize) { event.stopPropagation?.(); }
            event.preventDefault?.();
        },
        handlePointerMove(event) {
            if (this.marqueeStart && (pointerId === null || event.pointerId === pointerId)) {
                const rect = this.marqueeStart.rect;
                const x = clamp((event.clientX - rect.left) / rect.width * 100, 0, 100);
                const y = clamp((event.clientY - rect.top) / rect.height * 100, 0, 100);
                const left = Math.min(x, this.marqueeStart.x);
                const top = Math.min(y, this.marqueeStart.y);
                const right = Math.max(x, this.marqueeStart.x);
                const bottom = Math.max(y, this.marqueeStart.y);
                this.selectionBox = { left, top, width: right - left, height: bottom - top };
                this.marqueeStart.moved = Math.hypot(event.clientX - this.marqueeStart.clientX, event.clientY - this.marqueeStart.clientY) >= 3;
                this.selectedIds = this.elements
                    .filter(item => !item.is_locked && item.x < right && item.x + item.width > left && item.y < bottom && item.y + item.height > top)
                    .map(item => item.id);
                this.selectedId = this.selectedIds.at(-1) || null;
                return;
            }
            if ((!this.isDragging && !this.isResizing) || (pointerId !== null && event.pointerId !== pointerId)) { return; }
            const sheet = document.getElementById('certificateCanvasSheet');
            if (this.activeElementId === '__signature_group__' && signatureGroupStart) {
                const container = this.ensureSignatureContainer();
                const rect = sheet?.getBoundingClientRect();
                if (!rect?.width || !rect?.height) { return; }
                const requestedDeltaXcm = (event.clientX - this.dragStartX) / rect.width * this.pageWidthMm / 10;
                const requestedDeltaYcm = (event.clientY - this.dragStartY) / rect.height * this.pageHeightMm / 10;
                const marginCm = this.referenceMarginMm / 10;
                container.x_cm = round(clamp(this.initialElementX + requestedDeltaXcm, marginCm, this.pageWidthMm / 10 - marginCm - container.width_cm));
                container.y_cm = round(clamp(this.initialElementY + requestedDeltaYcm, marginCm, this.pageHeightMm / 10 - marginCm - container.height_cm));
                const deltaXcm = container.x_cm - this.initialElementX;
                const deltaYcm = container.y_cm - this.initialElementY;
                container.position = 'custom';
                signatureGroupStart.forEach(start => {
                    const element = this.elements.find(item => item.id === start.id);
                    if (!element) { return; }
                    element.x = round(clamp(start.x + deltaXcm / (this.pageWidthMm / 10) * 100, 0, 100 - element.width));
                    element.y = round(clamp(start.y + deltaYcm / (this.pageHeightMm / 10) * 100, 0, 100 - element.height));
                    element._studioGeometryManual = true;
                });
                this.markDirty();
                event.preventDefault?.();
                return;
            }
            const element = this.elements.find(item => item.id === this.activeElementId);
            if (!sheet || !element || element.is_locked) { return; }
            const rect = sheet.getBoundingClientRect();
            if (!rect.width || !rect.height) { return; }
            const dx = (event.clientX - this.dragStartX) / rect.width * 100;
            const dy = (event.clientY - this.dragStartY) / rect.height * 100;
            if (this.isDragging) {
                const items = this.gestureElements.length ? this.gestureElements : [{ id: element.id, x: this.initialElementX, y: this.initialElementY, width: element.width, height: element.height }];
                const minX = Math.min(...items.map(item => item.x)), minY = Math.min(...items.map(item => item.y));
                const maxX = Math.max(...items.map(item => item.x + item.width)), maxY = Math.max(...items.map(item => item.y + item.height));
                let moveX = clamp(dx, -minX, 100 - maxX), moveY = clamp(dy, -minY, 100 - maxY);
                this.smartGuides = []; this.distanceLabel = '';
                this.showSnapX = false;
                this.showSnapY = false;
                if (this.snapEnabled) {
                    const moving = items.map(item => ({ l:item.x+moveX, c:item.x+item.width/2+moveX, r:item.x+item.width+moveX, t:item.y+moveY, m:item.y+item.height/2+moveY, b:item.y+item.height+moveY }));
                    const targets = this.elements.filter(item => !this.selectedIds.includes(item.id)
                        && !item.is_locked && item.is_visible !== false && this.isElementVisible(item));
                    const xTargets = [
                        { value: 0, source: 'canvas-edge' },
                        { value: 50, source: 'canvas-center' },
                        { value: 100, source: 'canvas-edge' },
                        ...targets.flatMap(target => {
                            const left = Number(target.x);
                            const right = left + Number(target.width);
                            return [
                                { value: left, source: 'element' },
                                { value: (left + right) / 2, source: 'element' },
                                { value: right, source: 'element' },
                            ];
                        }),
                    ];
                    const yTargets = [
                        { value: 0, source: 'canvas-edge' },
                        { value: 50, source: 'canvas-center' },
                        { value: 100, source: 'canvas-edge' },
                        ...targets.flatMap(target => {
                            const top = Number(target.y);
                            const bottom = top + Number(target.height);
                            return [
                                { value: top, source: 'element' },
                                { value: (top + bottom) / 2, source: 'element' },
                                { value: bottom, source: 'element' },
                            ];
                        }),
                    ];
                    const findBestSnap = (anchors, possibleTargets, currentMove, minMove, maxMove) => {
                        let best = null;
                        anchors.forEach(anchor => possibleTargets.forEach(target => {
                            const delta = target.value - anchor;
                            const distance = Math.abs(delta);
                            const resultingMove = currentMove + delta;
                            const isCanvasCenterTie = best
                                && Math.abs(distance - Math.abs(best.delta)) < 0.000001
                                && target.source === 'canvas-center'
                                && best.source !== 'canvas-center';
                            if (distance < 1.1
                                && resultingMove >= minMove
                                && resultingMove <= maxMove
                                && (!best || distance < Math.abs(best.delta) || isCanvasCenterTie)) {
                                best = { delta, line: target.value, source: target.source };
                            }
                        }));
                        return best;
                    };
                    const bestX = findBestSnap(moving.flatMap(box => [box.l, box.c, box.r]), xTargets, moveX, -minX, 100 - maxX);
                    const bestY = findBestSnap(moving.flatMap(box => [box.t, box.m, box.b]), yTargets, moveY, -minY, 100 - maxY);
                    if (bestX) {
                        moveX += bestX.delta;
                        this.showSnapX = bestX.source === 'canvas-center';
                        if (!this.showSnapX) { this.smartGuides.push({ axis: 'x', value: bestX.line }); }
                    }
                    if (bestY) {
                        moveY += bestY.delta;
                        this.showSnapY = bestY.source === 'canvas-center';
                        if (!this.showSnapY) { this.smartGuides.push({ axis: 'y', value: bestY.line }); }
                    }
                }
                moveX = clamp(round(moveX), -minX, 100 - maxX);
                moveY = clamp(round(moveY), -minY, 100 - maxY);
                this.gestureElements.forEach(start => { const item=this.elements.find(candidate=>candidate.id===start.id); if(item){item.x=round(start.x+moveX);item.y=round(start.y+moveY);item._studioGeometryManual=true;} });
                this.distanceLabel=`Δ ${round(moveX)}% × ${round(moveY)}%`;
            } else {
                element.width = clamp(this.initialElementW + dx, 1, 100 - element.x);
                element.height = clamp(this.initialElementH + dy, 1, 100 - element.y);
            }
            this.boundElement(element);
            element._studioGeometryManual = true;
            this.markDirty();
            event.preventDefault?.();
        },
        releasePointer() {
            if (pointerId !== null && typeof pointerTarget?.releasePointerCapture === 'function') {
                try { pointerTarget.releasePointerCapture(pointerId); } catch (error) { /* The browser may already have released capture. */ }
            }
            pointerTarget = null;
            pointerId = null;
        },
        handlePointerUp(event = {}) {
            if (this.marqueeStart) {
                const moved = this.marqueeStart.moved;
                this.marqueeStart = null;
                this.selectionBox = null;
                this.releasePointer();
                if (moved) {
                    this.ignoreCanvasClick = true;
                    clearTimeout(ignoreCanvasClickTimer);
                    ignoreCanvasClickTimer = setTimeout(() => { this.ignoreCanvasClick = false; }, 0);
                } else {
                    this.selectElement(null);
                }
                return;
            }
            if ((!this.isDragging && !this.isResizing) || (pointerId !== null && event.pointerId !== undefined && event.pointerId !== pointerId)) { return; }
            this.releasePointer();
            this.isDragging = false;
            this.isResizing = false;
            this.activeElementId = null;
            signatureGroupStart = null;
            this.showSnapX = false;
            this.showSnapY = false;
            gestureState = null;
            gestureRedo = [];
            this.pushHistoryState();
        },
        handlePointerCancel(event = {}) {
            if ((!this.isDragging && !this.isResizing) || (pointerId !== null && event.pointerId !== undefined && event.pointerId !== pointerId)) { return; }
            const previous = gestureState;
            const previousRedo = gestureRedo;
            this.releasePointer();
            this.isDragging = false;
            this.isResizing = false;
            this.activeElementId = null;
            signatureGroupStart = null;
            this.showSnapX = false;
            this.showSnapY = false;
            gestureState = null;
            gestureRedo = [];
            if (previous) { this.restoreState(previous); }
            this.redoStack = previousRedo;
        },
        handleMouseMove(event) { this.handlePointerMove(event); },
        handleMouseUp(event = {}) { this.handlePointerUp(event); },

        handleKeyDown(event) {
            if (handledKeys.has(event)) { return; }
            handledKeys.add(event);
            const key = event.key?.toLowerCase();
            if (key === 'escape') {
                if (this.isDragging || this.isResizing) { this.handlePointerCancel(); }
                this.closeVersionDialog();
                this.closePanels();
                return;
            }
            const modifier = event.ctrlKey || event.metaKey;
            if (modifier && key === 's') {
                event.preventDefault();
                this.refreshDirtyState();
                if (this.isDirty && !this.isConflict && !this.isRestoringDraft) { this.scheduleAutoSave(0); }
                return;
            }
            const target = event.target;
            const editing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(target?.tagName) || target?.isContentEditable || target?.closest?.('[contenteditable="true"]');
            if (editing || this.showVersionDialog || this.isSaving) { return; }
            if (modifier && key === 'z') { event.preventDefault(); event.shiftKey ? this.redo() : this.undo(); return; }
            if (modifier && key === 'y') { event.preventDefault(); this.redo(); return; }
            if (modifier && key === 'd') {
                if (this.selectedIds.length > 1) { this.duplicateSelection(); }
                else if (this.selectedId) { this.duplicateElement(this.selectedId); }
                event.preventDefault();
                return;
            }
            if ((key === 'delete' || key === 'backspace') && this.selectedIds.length > 1) {
                event.preventDefault();
                this.deleteSelection();
                return;
            }
            const element = this.selectedElement;
            if (!element || element.is_locked || event.altKey || modifier) { return; }
            const step = event.shiftKey ? 2 : 0.5;
            if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) {
                event.preventDefault();
                const targets = (this.selectedIds.length > 1 ? this.selectedElements : [element]).filter(item => !item.is_locked);
                const minX = Math.min(...targets.map(item => Number(item.x)));
                const minY = Math.min(...targets.map(item => Number(item.y)));
                const maxX = Math.max(...targets.map(item => Number(item.x) + Number(item.width)));
                const maxY = Math.max(...targets.map(item => Number(item.y) + Number(item.height)));
                const moveX = event.key === 'ArrowLeft' ? -step : (event.key === 'ArrowRight' ? step : 0);
                const moveY = event.key === 'ArrowUp' ? -step : (event.key === 'ArrowDown' ? step : 0);
                const deltaX = clamp(moveX, -minX, 100 - maxX);
                const deltaY = clamp(moveY, -minY, 100 - maxY);
                targets.forEach(item => {
                    item.x = round(Number(item.x) + deltaX);
                    item.y = round(Number(item.y) + deltaY);
                    item._studioGeometryManual = true;
                });
                this.markDirty();
            } else if (key === 'delete' || key === 'backspace') {
                event.preventDefault();
                this.deleteElement(element.id);
            }
        },

        createElement(type, properties = {}) {
            return { id: `el_${Date.now()}_${++idSequence}`, type, name: type, x: 10, y: 40, width: 80, height: 8, z_index: 20, opacity: 1, rotation: 0, is_visible: true, is_locked: false, is_mandatory: false, styles: {}, ...properties };
        },
        insertElement(element) {
            this.commitChange(() => {
                element._studioAdded = true;
                this.elements.push(element);
                this.selectedId = element.id;
                if (this.isSignatureType(element.type)) { this.fitSignatureBlock({ commit: false, recalculateDimensions: true }); }
            });
            this.activePanel = 'canvas';
        },
        markElementGeometryManual(element) {
            if (!element) { return; }
            element._studioGeometryManual = true;
            this.markDirty();
        },
        addTextElement(type, defaultContent, fontSize = 12, isBold = false, fontStyle = 'normal') {
            this.insertElement(this.createElement(type, { name: defaultContent.slice(0, 20).toUpperCase(), content: defaultContent, styles: { font_size: fontSize, font_weight: isBold ? 'bold' : 'normal', font_style: fontStyle, text_align: 'center', text_color: this.schema.text_color || '#1e293b' } }));
        },
        get academicFields() {
            const variable = name => '{' + '{' + name + '}' + '}';
            return {
                qualification: { name: 'Calificación', content: 'Calificación: ' + variable('certificado.puntaje'), visibility_rule: 'with_score', height: 4, font_size: 14, tokens: ['certificado.puntaje', 'certificado.calificacion'] },
                mention: { name: 'Mención académica', content: variable('certificado.mencion'), visibility_rule: 'with_score', height: 3, font_size: 11, tokens: ['certificado.mencion'] },
                validity: { name: 'Vigencia del certificado', content: variable('certificado.vigencia'), visibility_rule: 'always', height: 3, font_size: 10, tokens: ['certificado.vigencia', 'certificado.vigencia_corta'] },
                expiration: { name: 'Fecha de vencimiento', content: 'Válido hasta el ' + variable('certificado.fecha_vencimiento'), visibility_rule: 'temporary', height: 3, font_size: 10, tokens: ['certificado.fecha_vencimiento'] },
                modality: { name: 'Modalidad de certificación', content: variable('certificado.modalidad'), visibility_rule: 'always', height: 4, font_size: 14, tokens: ['certificado.modalidad'] },
                role: { name: 'Rol del participante', content: variable('participante.rol'), visibility_rule: 'always', height: 3, font_size: 11, tokens: ['participante.rol'] }
            };
        },
        hasAcademicField(field) {
            const definition = this.academicFields[field];
            return Boolean(definition && this.elements.some(element => element.data_field === field || definition.tokens.some(token => new RegExp('\\{\\{\\s*' + token.replaceAll('.', '\\.') + '\\s*\\}\\}').test(element.content || ''))));
        },
        academicFieldPosition(height) {
            const obstacles = this.elements.filter(element => element.is_visible !== false
                && !['watermark', 'background'].includes(element.type)
                && !this.isLineType(element.type)
                && !(element.type === 'shape' && this.shapeGeometry(element.shape).type === 'line')
                && !(element.type === 'shape' && ['transparent', 'none'].includes(String(element.styles?.fill || '').toLowerCase()))
                && Number(element.opacity ?? 1) > 0
                && Number(element.width) > 0
                && Number(element.height) > 0);
            const preferredY = 58;

            for (let width = 76; width >= 24; width -= 8) {
                const xCandidates = new Set();
                for (let x = 0; x <= 100 - width; x += 4) { xCandidates.add(x); }
                xCandidates.add((100 - width) / 2);
                obstacles.forEach(element => {
                    xCandidates.add(Number(element.x) + Number(element.width) + 0.5);
                    xCandidates.add(Number(element.x) - width - 0.5);
                });

                const yCandidates = new Set();
                for (let y = 0; y <= 100 - height; y += 2) { yCandidates.add(y); }
                obstacles.forEach(element => {
                    yCandidates.add(Number(element.y) + Number(element.height) + 0.5);
                    yCandidates.add(Number(element.y) - height - 0.5);
                });

                const sortedX = [...xCandidates]
                    .filter(x => x >= 0 && x + width <= 100)
                    .sort((first, second) => Math.abs(first + width / 2 - 50) - Math.abs(second + width / 2 - 50));
                const sortedY = [...yCandidates]
                    .filter(y => y >= 0 && y + height <= 100)
                    .sort((first, second) => Math.abs(first + height / 2 - preferredY) - Math.abs(second + height / 2 - preferredY));

                for (const y of sortedY) {
                    for (const x of sortedX) {
                        const overlapsObstacle = obstacles.some(element => x < Number(element.x) + Number(element.width) + 0.4
                            && x + width + 0.4 > Number(element.x)
                            && y < Number(element.y) + Number(element.height) + 0.4
                            && y + height + 0.4 > Number(element.y));
                        if (!overlapsObstacle) { return { x: round(x), y: round(y), width, height }; }
                    }
                }
            }

            return null;
        },
        addCertificateField(field) {
            const definition = this.academicFields[field];
            if (!definition) { return; }
            const existing = this.elements.find(element => element.data_field === field || definition.tokens.some(token => new RegExp('\\{\\{\\s*' + token.replaceAll('.', '\\.') + '\\s*\\}\\}').test(element.content || '')));
            if (existing) { this.selectElement(existing.id); this.openInspector(); return; }
            const position = this.academicFieldPosition(definition.height);
            if (!position) { this.previewNotice = 'No hay espacio libre para este bloque. Mueve o reduce un elemento antes de insertarlo.'; return; }
            this.insertElement(this.createElement('text', { ...position, data_field: field, name: definition.name, content: definition.content, visibility_rule: definition.visibility_rule, styles: { font_size: definition.font_size, font_weight: field === 'qualification' ? 'bold' : 'normal', text_align: 'center', text_color: this.schema.primary_color || this.schema.text_color } }));
        },
        addQrElement() {
            const element = this.createElement('qr', { name: 'CÓDIGO QR OFICIAL', x: 82, y: 72, ...this.qrDimensions(32), z_index: 25 });
            this.boundElement(element);
            this.insertElement(element);
            this.openInspector();
        },
        addSignatureBlock() {
            this.insertElement(this.createElement('signature_block', { name: 'BLOQUE DE FIRMA MANUSCRITA', manual_signature: true, x: 35, y: 74, width: 30, height: 14, z_index: 22, content: 'Nombre de la autoridad', subtitle: 'Cargo de la autoridad', styles: { signature_line_width: 88, signature_line_color: this.schema.primary_color || '#024966', signature_line_thickness: 0.7, signature_name_size: 11.5, signature_title_size: 9.5 } }));
        },
        addDecorativeLine() { this.insertElement(this.createElement('divider', { name: 'LÍNEA ORNAMENTAL', x: 25, y: 35, width: 50, height: 2, z_index: 15, opacity: 0.8, styles: { height: 2 } })); },
        addShape(preset) {
            if (preset === 'decorative_line') {
                this.addDecorativeLine();
                return;
            }
            const settings = {
                top: [0, 0, 100, 3, 1], bottom: [0, 97, 100, 3, 1],
                side: [0, 0, 4, 100, 1], right_band: [96, 0, 4, 100, 1],
                rectangle: [15, 38, 70, 20, .12], rounded_rectangle: [20, 38, 60, 22, .12],
                square: [40, 38, 20, 20 * this.canvasWidth / this.canvasHeight, .12],
                ellipse: [35, 43, 30, 14 * this.canvasWidth / this.canvasHeight, .12],
                circle: [40, 40, 20, 20 * this.canvasWidth / this.canvasHeight, .12],
                triangle: [37, 36, 26, 28 * this.canvasWidth / this.canvasHeight, .12],
                right_triangle: [37, 36, 26, 28 * this.canvasWidth / this.canvasHeight, .12],
                diamond: [38, 35, 24, 30 * this.canvasWidth / this.canvasHeight, .12],
                pentagon: [38, 35, 24, 30 * this.canvasWidth / this.canvasHeight, .12],
                hexagon: [38, 35, 24, 30 * this.canvasWidth / this.canvasHeight, .12],
                star: [38, 35, 24, 30 * this.canvasWidth / this.canvasHeight, .12],
                chevron: [37, 38, 26, 24 * this.canvasWidth / this.canvasHeight, .12],
                line_horizontal: [25, 49, 50, 2, 1], line_vertical: [49, 25, 2, 50, 1],
                line_diagonal_up: [28, 35, 44, 30 * this.canvasWidth / this.canvasHeight, 1],
                line_diagonal_down: [28, 35, 44, 30 * this.canvasWidth / this.canvasHeight, 1],
                line_dashed: [25, 49, 50, 2, 1],
                arrow_up: [39, 36, 22, 28 * this.canvasWidth / this.canvasHeight, .12],
                arrow_down: [39, 36, 22, 28 * this.canvasWidth / this.canvasHeight, .12],
                arrow_left: [35, 39, 30, 22 * this.canvasWidth / this.canvasHeight, .12],
                arrow_right: [35, 39, 30, 22 * this.canvasWidth / this.canvasHeight, .12],
            }[preset];
            const presetDefinition = this.shapePresets.find(item => item.id === preset);
            if (!settings || !presetDefinition) { return; }
            const [x, y, width, height, opacity] = settings;
            const shape = presetDefinition.shape;
            const element = this.createElement('shape', {
                name: presetDefinition.label,
                shape,
                x,
                y,
                width,
                height,
                opacity,
                z_index: 2,
                styles: {
                    fill: shape.startsWith('line_') ? 'transparent' : '#ffffff',
                    border_color: this.schema.secondary_color || '#efb43c',
                    border_width: shape.startsWith('line_') ? 1.5 : 0,
                    border_style: preset === 'line_dashed' ? 'dashed' : 'solid',
                    border_radius: shape === 'rounded_rectangle' ? 12 : 0,
                },
            });
            this.commitChange(() => { element._studioAdded = true; this.schema.layout_version = 2; this.elements.push(element); this.selectedId = element.id; });
            this.activePanel = 'canvas';
        },
        isVisualAsset(asset) {
            const mimeType = String(asset?.mime_type || '').toLowerCase();
            const format = String(asset?.format || '').toLowerCase();
            return mimeType.startsWith('image/') || ['svg', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'bmp'].includes(format);
        },
        insertAssetToCanvas(asset) {
            if (!this.isVisualAsset(asset)) {
                this.previewNotice = 'Este archivo es un documento de consulta y no se puede insertar como imagen en el certificado.';
                return;
            }
            const category = asset.category || asset.type;
            const type = ({ logo: 'logo', watermark: 'watermark', stamp: 'stamp', background: 'background', signature: 'signature' })[category] || 'image';
            const watermark = type === 'watermark';
            const background = type === 'background';
            this.insertElement(this.createElement(type, { name: asset.name, x: background ? 0 : (watermark ? 25 : 8), y: background ? 0 : (watermark ? 25 : 8), width: background ? 100 : (watermark ? 50 : 12), height: background ? 100 : (watermark ? 50 : 12), z_index: background ? 0 : (watermark ? 2 : 25), opacity: watermark ? 0.08 : 1, asset_id: asset.id, asset_url: asset.url, styles: { object_fit: 'contain' } }));
        },
        deleteElement(id) {
            const element = this.elements.find(item => item.id === id);
            if (!element || element.is_locked || element.is_mandatory) { return; }
            this.commitChange(() => {
                this.elements = this.elements.filter(item => item.id !== id);
                this.selectedIds = this.selectedIds.filter(selectedId => selectedId !== id);
                if (this.selectedId === id) { this.selectedId = null; }
                if (this.isSignatureType(element.type)) {
                    if (this.signatureElements.length) { this.fitSignatureBlock({ commit: false, recalculateDimensions: true }); }
                    else if (this.schema.page?.signature_container) { delete this.schema.page.signature_container; }
                }
            });
        },
        deleteSelection() {
            const selectedIds = new Set(this.selectedIds);
            const removable = this.elements.filter(element => selectedIds.has(element.id) && !element.is_locked && !element.is_mandatory);
            if (!removable.length) { return false; }
            this.commitChange(() => {
                const removedSignature = removable.some(element => this.isSignatureType(element.type));
                const removedIds = new Set(removable.map(element => element.id));
                this.elements = this.elements.filter(element => !removedIds.has(element.id));
                this.selectedIds = this.selectedIds.filter(id => !removedIds.has(id));
                this.selectedId = this.selectedIds.at(-1) || null;
                if (removedSignature) {
                    if (this.signatureElements.length) { this.fitSignatureBlock({ commit: false, recalculateDimensions: true }); }
                    else if (this.schema.page?.signature_container) { delete this.schema.page.signature_container; }
                }
            });
            return true;
        },
        duplicateElement(id) {
            const original = this.elements.find(item => item.id === id);
            if (!original || original.is_locked) { return; }
            const copy = { ...clone(original), id: `el_${Date.now()}_${++idSequence}`, name: `${original.name || original.type} (Copia)`, x: Number(original.x) + 2, y: Number(original.y) + 2, is_mandatory: false, is_locked: false };
            this.boundElement(copy);
            this.insertElement(copy);
        },
        duplicateSelection() {
            const originals = this.selectedElements.filter(element => !element.is_locked);
            if (!originals.length) { return false; }
            const minX = Math.min(...originals.map(element => Number(element.x)));
            const minY = Math.min(...originals.map(element => Number(element.y)));
            const maxX = Math.max(...originals.map(element => Number(element.x) + Number(element.width)));
            const maxY = Math.max(...originals.map(element => Number(element.y) + Number(element.height)));
            const offsetX = maxX + 2 <= 100 ? 2 : (minX >= 2 ? -2 : 0);
            const offsetY = maxY + 2 <= 100 ? 2 : (minY >= 2 ? -2 : 0);
            this.commitChange(() => {
                const copies = originals.map(original => {
                    const copy = {
                        ...clone(original),
                        id: `el_${Date.now()}_${++idSequence}`,
                        name: `${original.name || original.type} (Copia)`,
                        x: Number(original.x) + offsetX,
                        y: Number(original.y) + offsetY,
                        is_mandatory: false,
                        is_locked: false,
                        _studioAdded: true,
                    };
                    this.boundElement(copy);
                    return copy;
                });
                this.elements.push(...copies);
                this.selectedIds = copies.map(copy => copy.id);
                this.selectedId = copies.at(-1)?.id || null;
                if (copies.some(copy => this.isSignatureType(copy.type))) {
                    this.fitSignatureBlock({ commit: false, recalculateDimensions: true });
                }
            });
            return true;
        },
        toggleVisibility(id) {
            const element = this.elements.find(item => item.id === id);
            if (!element || element.is_locked) { return; }
            this.commitChange(() => { element.is_visible = element.is_visible === false; });
        },
        toggleLock(id) {
            const element = this.elements.find(item => item.id === id);
            if (element) { this.commitChange(() => { element.is_locked = !element.is_locked; }); }
        },
        alignElementCenter(axis) {
            const element = this.selectedElement;
            if (!element || element.is_locked) { return; }
            this.commitChange(() => { if (axis === 'x') { element.x = (100 - element.width) / 2; } else { element.y = (100 - element.height) / 2; } element._studioGeometryManual = true; this.boundElement(element); });
        },
        bringToFront(id) {
            const element = this.elements.find(item => item.id === id);
            if (element && !element.is_locked) { this.commitChange(() => { element.z_index = Math.max(10, ...this.elements.map(item => Number(item.z_index) || 0)) + 1; }); }
        },
        sendToBack(id) {
            const element = this.elements.find(item => item.id === id);
            if (element && !element.is_locked) { this.commitChange(() => { element.z_index = Math.min(0, ...this.elements.map(item => Number(item.z_index) || 0)) - 1; }); }
        },
        changeFontSize(delta) {
            const element = this.selectedElement;
            if (!element || element.is_locked) { return; }
            element.styles.font_size = clamp(Number(element.styles.font_size || element.font_size || 12) + delta, 6, 72);
            element.font_size = element.styles.font_size;
            this.markDirty();
        },
        setTextAlign(align) {
            const element = this.selectedElement;
            if (!element || element.is_locked) { return; }
            element.styles.text_align = align;
            element.text_align = align;
            this.markDirty();
        },
        insertVariable(variable) {
            const element = this.selectedElement;
            const editor = this.$refs?.tokenEditor;
            if (!element || element.is_locked || !this.isTextType(element.type)) { return; }
            if (!editor) {
                element.content = [element.content?.trim(), variable].filter(Boolean).join(' ');
                this.markDirty();
                return;
            }
            const selection = window.getSelection?.();
            const range = selection?.rangeCount && editor.contains(selection.anchorNode) ? selection.getRangeAt(0) : document.createRange();
            if (!selection?.rangeCount || !editor.contains(selection.anchorNode)) { range.selectNodeContents(editor); range.collapse(false); }
            const previousText = range.startContainer.nodeType === 3 ? range.startContainer.nodeValue?.slice(0, range.startOffset) : '';
            const followingText = range.endContainer.nodeType === 3 ? range.endContainer.nodeValue?.slice(range.endOffset) : '';
            const leadingSpace = previousText && !/\s$/.test(previousText) ? ' ' : '';
            const trailingSpace = !/^\s/.test(followingText) ? ' ' : '';
            const token = document.createElement('span');
            token.dataset.templateToken = variable;
            token.contentEditable = 'false';
            token.className = 'mx-0.5 inline-flex rounded-md border border-violet-200 bg-violet-100 px-1.5 py-0.5 align-baseline font-mono text-[0.9em] font-semibold text-violet-800';
            token.textContent = variable;
            range.deleteContents();
            const fragment = document.createDocumentFragment();
            if (leadingSpace) { fragment.append(document.createTextNode(leadingSpace)); }
            fragment.append(token);
            const spacer = trailingSpace ? document.createTextNode(trailingSpace) : null;
            if (spacer) { fragment.append(spacer); }
            range.insertNode(fragment);
            range.setStartAfter(spacer || token);
            range.collapse(true);
            selection?.removeAllRanges();
            selection?.addRange(range);
            this.syncTokenEditor();
        },
        toggleOrientation() {
            this.commitChange(() => { this.orientation = this.orientation === 'landscape' ? 'portrait' : 'landscape'; });
            if (this.autoFit) { this.nextRender(() => this.fitCanvas()); }
        },

        autoAdaptLayout(forceOrientation = null) {
            this.commitChange(() => {
                this.previewNotice = '';
                if (forceOrientation === 'portrait' || forceOrientation === 'landscape') { this.orientation = forceOrientation; }

                const marginMm = this.referenceMarginMm;
                const marginX = marginMm / this.pageWidthMm * 100;
                const marginY = marginMm / this.pageHeightMm * 100;
                const addedElements = this.elements.filter(element => element._studioAdded === true);
                const movable = addedElements.filter(element => !element.is_locked && element._studioGeometryManual !== true);
                const placeInMillimeters = (element, x, y) => {
                    element.x = round(x / this.pageWidthMm * 100);
                    element.y = round(y / this.pageHeightMm * 100);
                };

                if (!addedElements.length) { return; }
                if (!movable.length && addedElements.every(element => element.is_locked)) {
                    this.previewNotice = 'Todos los elementos están bloqueados; no se modificó la composición.';
                    return;
                }
                movable.forEach(element => {
                    if (this.isSignatureType(element.type)) { return; }
                    const fullBleed = element.type === 'background' || element.type === 'watermark' || (element.type === 'shape' && (Number(element.width) >= 90 || Number(element.height) >= 90 || Number(element.x) < 1 || Number(element.y) < 1));
                    const elementMarginX = fullBleed ? 0 : marginX;
                    const elementMarginY = fullBleed ? 0 : marginY;
                    element.x = round(clamp(element.x, elementMarginX, 100 - elementMarginX - element.width));
                    element.y = round(clamp(element.y, elementMarginY, 100 - elementMarginY - element.height));
                });

                const logos = movable.filter(element => element.type === 'logo');
                const signatures = this.signatureElements;
                const qrCodes = movable.filter(element => this.isQrType(element.type));
                const photos = movable.filter(element => element.type === 'image' || element.type === 'photo' || /marco.*foto|marco.*phot|\bfoto\b|\bphotograph/i.test(element.name || ''));
                const decorations = movable.filter(element => ['shape', 'divider', 'decorative_line', 'line', 'background', 'watermark'].includes(element.type));
                const textElements = movable.filter(element => !logos.includes(element) && !signatures.includes(element) && !qrCodes.includes(element) && !photos.includes(element) && !decorations.includes(element) && this.isTextType(element.type));

                const logoHeightMm = logos.reduce((height, element) => Math.max(height, element.height * this.pageHeightMm / 100), 0);
                const logoTopMm = marginMm;
                this.arrangeAssetGroup(logos, {
                    x: marginX,
                    y: marginY,
                    width: 100 - 2 * marginX,
                    height: Math.max(12, logoHeightMm / this.pageHeightMm * 100 / 0.82 + 1),
                }, false);
                const assetHeaderTopMm = logoTopMm + logoHeightMm + (logos.length ? 4 : 0);
                const newSignatures = movable.filter(element => this.isSignatureType(element.type));
                const qrWidth = qrCodes.reduce((width, element) => Math.max(width, Number(element.width) || 0), 0);
                const signatureGap = qrWidth ? 3 / this.pageWidthMm * 100 : 0;
                const signatureRegionWidth = Math.max(10, 100 - 2 * marginX - qrWidth - signatureGap);
                const signatureRegionHeight = Math.min(24, 100 - marginY - 70);
                this.arrangeAssetGroup(newSignatures, {
                    x: marginX,
                    y: 100 - marginY - signatureRegionHeight,
                    width: signatureRegionWidth,
                    height: signatureRegionHeight,
                }, true);

                let photoBottomMm = assetHeaderTopMm;
                const photoColumnBottoms = [assetHeaderTopMm, assetHeaderTopMm];
                photos.forEach((element, index) => {
                    const widthMm = element.width * this.pageWidthMm / 100;
                    const heightMm = element.height * this.pageHeightMm / 100;
                    const rightColumn = index % 2 === 0;
                    const column = rightColumn ? 0 : 1;
                    const xMm = rightColumn ? this.pageWidthMm - marginMm - widthMm : marginMm;
                    const yMm = photoColumnBottoms[column];
                    placeInMillimeters(element, xMm, yMm);
                    photoColumnBottoms[column] += heightMm + 4;
                    photoBottomMm = Math.max(photoBottomMm, yMm + heightMm);
                });

                qrCodes.forEach((element, index) => {
                    const widthMm = element.width * this.pageWidthMm / 100;
                    const heightMm = element.height * this.pageHeightMm / 100;
                    placeInMillimeters(element, this.pageWidthMm - marginMm - widthMm, this.pageHeightMm - marginMm - heightMm - index * (heightMm + 3));
                });

                const roleOrder = { certificate: 0, intro: 1, beneficiary: 2, document: 3, body: 4, date: 5, other: 6 };
                const headers = textElements.filter(element => ['header', 'subtitle'].includes(this.getAutoFitRole(element)))
                    .sort((first, second) => Number(this.getAutoFitRole(first) === 'subtitle') - Number(this.getAutoFitRole(second) === 'subtitle'));
                const photoLabels = textElements.filter(element => /foto|fotograf|photograph/i.test(`${element.name || ''} ${element.content || ''}`));
                const content = textElements.filter(element => !headers.includes(element) && !photoLabels.includes(element))
                    .sort((first, second) => roleOrder[this.getAutoFitRole(first)] - roleOrder[this.getAutoFitRole(second)] || Number(first.y) - Number(second.y));
                const photoWidthMm = photos.reduce((width, element) => Math.max(width, element.width * this.pageWidthMm / 100), 0);
                const headerWidthMm = Math.max(10, this.pageWidthMm - marginMm * 2 - (photoWidthMm ? photoWidthMm + 5 : 0));
                let headerY = assetHeaderTopMm;

                headers.forEach(element => {
                    const widthMm = Math.min(element.width * this.pageWidthMm / 100, headerWidthMm);
                    const heightMm = element.height * this.pageHeightMm / 100;
                    element.width = round(widthMm / this.pageWidthMm * 100);
                    placeInMillimeters(element, marginMm + (headerWidthMm - widthMm) / 2, headerY);
                    headerY += heightMm + 1.5;
                });

                photoLabels.forEach((element, index) => {
                    const photo = photos[index];
                    if (!photo) { return; }
                    const widthMm = Math.min(element.width * this.pageWidthMm / 100, photo.width * this.pageWidthMm / 100);
                    const heightMm = element.height * this.pageHeightMm / 100;
                    const photoXmm = photo.x * this.pageWidthMm / 100;
                    const photoYmm = photo.y * this.pageHeightMm / 100;
                    const photoHeightMm = photo.height * this.pageHeightMm / 100;
                    element.width = round(widthMm / this.pageWidthMm * 100);
                    placeInMillimeters(element, photoXmm + (photo.width * this.pageWidthMm / 100 - widthMm) / 2, photoYmm + photoHeightMm + 1);
                    photoBottomMm = Math.max(photoBottomMm, photoYmm + photoHeightMm + heightMm + 1);
                });

                const contentTopMm = Math.max(
                    headerY + (headers.length ? 3 : 0),
                    photoBottomMm + (photos.length ? 4 : 0),
                    logoTopMm + logoHeightMm + (logos.length ? 8 : 3),
                );
                const footerTopMm = signatures.length
                    ? Math.min(...signatures.map(element => element.y * this.pageHeightMm / 100)) - 5
                    : (qrCodes.length ? this.pageHeightMm - marginMm - Math.max(...qrCodes.map(element => element.height * this.pageHeightMm / 100)) - 5 : this.pageHeightMm - marginMm);
                const totalTextHeightMm = content.reduce((sum, element) => sum + element.height * this.pageHeightMm / 100, 0);
                const freeHeightMm = Math.max(0, footerTopMm - contentTopMm - totalTextHeightMm);
                const textGapMm = content.length > 1 ? Math.max(2, Math.min(8, freeHeightMm / (content.length - 1))) : 0;
                let textY = contentTopMm;

                content.forEach(element => {
                    const widthMm = Math.min(element.width * this.pageWidthMm / 100, this.pageWidthMm - marginMm * 2);
                    const heightMm = element.height * this.pageHeightMm / 100;
                    element.width = round(widthMm / this.pageWidthMm * 100);
                    placeInMillimeters(element, (this.pageWidthMm - widthMm) / 2, textY);
                    textY += heightMm + textGapMm;
                });

                movable.filter(element => !textElements.includes(element) && !logos.includes(element) && !signatures.includes(element) && !qrCodes.includes(element) && !photos.includes(element)).forEach(element => {
                    const fullBleed = element.type === 'background' || element.type === 'watermark' || (element.type === 'shape' && (Number(element.width) >= 90 || Number(element.height) >= 90 || Number(element.x) < 1 || Number(element.y) < 1));
                    const elementMarginX = fullBleed ? 0 : marginX;
                    const elementMarginY = fullBleed ? 0 : marginY;
                    element.x = round(clamp(element.x, elementMarginX, 100 - elementMarginX - element.width));
                    element.y = round(clamp(element.y, elementMarginY, 100 - elementMarginY - element.height));
                });

                const protectedAdditions = addedElements.filter(element => element.is_locked || element._studioGeometryManual === true);
                this.resolveContentOverlaps(movable.filter(element => !signatures.includes(element)), protectedAdditions);
                const excludedOverlapTypes = new Set(['shape', 'watermark', 'background']);
                const overlappingSignatures = movable.filter(element => signatures.includes(element) && this.elements.some(other =>
                    other.id !== element.id
                    && other.is_visible !== false
                    && !excludedOverlapTypes.has(other.type)
                    && !this.isLineType(other.type)
                    && element.x < Number(other.x) + Number(other.width) - 0.01
                    && element.x + element.width > Number(other.x) + 0.01
                    && element.y < Number(other.y) + Number(other.height) - 0.01
                    && element.y + element.height > Number(other.y) + 0.01
                ));
                if (overlappingSignatures.length) { this.resolveContentOverlaps(overlappingSignatures, protectedAdditions); }
                if (textY > footerTopMm) { this.previewNotice = 'El texto supera el espacio disponible entre el contenido y las firmas.'; }
            });
            if (this.autoFit) { this.nextRender(() => this.fitCanvas()); }
        },
        isTextType(type) { return ['text', 'header_title', 'header_subtitle', 'certificate_type', 'beneficiary_name', 'beneficiary_document', 'body_text', 'activity_dates', 'metadata_code'].includes(type); },
        setDocumentFontFamily(fontFamily) {
            if (typeof fontFamily !== 'string' || fontFamily.trim() === '') { return; }
            const previousFontFamily = this.schema.font_family || 'Helvetica';
            const isPredefinedTemplate = this.schema.layout_profile === 'predefined';
            this.schema.font_family = fontFamily;
            this.elements.forEach(element => {
                if (!this.isTextType(element.type) && !this.isSignatureType(element.type)) { return; }
                element.styles = element.styles || {};
                const elementFontFamily = element.styles.font_family || element.font_family;
                const isPresetDefaultFont = isPredefinedTemplate && elementFontFamily === 'DejaVu Serif';
                if (!elementFontFamily || elementFontFamily === previousFontFamily || isPresetDefaultFont) {
                    element.styles.font_family = fontFamily;
                }
            });
            this.markDirty();
        },
        setOrnamentalFrameStyle(style) {
            const appearances = {
                institutional: {
                    outer: { border_width: 1.2, border_color: this.schema.primary_color || '#024966', border_style: 'solid' },
                    inner: { border_width: 0.6, border_color: this.schema.secondary_color || '#d4af37', border_style: 'solid' },
                    corners: false
                },
                'ornamental-double': {
                    outer: { border_width: 1.4, border_color: this.schema.secondary_color || '#d4af37', border_style: 'double' },
                    inner: { border_width: 0.7, border_color: this.schema.primary_color || '#024966', border_style: 'solid' },
                    corners: false
                },
                'gold-filigree': {
                    outer: { border_width: 1.8, border_color: this.schema.secondary_color || '#d4af37', border_style: 'solid' },
                    inner: { border_width: 0.7, border_color: this.schema.secondary_color || '#d4af37', border_style: 'dashed' },
                    corners: false
                },
                'modern-line': {
                    outer: { border_width: 1.2, border_color: this.schema.primary_color || '#024966', border_style: 'solid' },
                    inner: null,
                    corners: false
                },
                minimalist: {
                    outer: { border_width: 0.65, border_color: this.schema.primary_color || '#024966', border_style: 'solid' },
                    inner: null,
                    corners: false
                },
                'double-line': {
                    outer: { border_width: 1.4, border_color: this.schema.primary_color || '#024966', border_style: 'double' },
                    inner: { border_width: 0.7, border_color: this.schema.secondary_color || '#d4af37', border_style: 'solid' },
                    corners: false
                },
                'decorative-corners': {
                    outer: { border_width: 0.8, border_color: this.schema.secondary_color || '#d4af37', border_style: 'solid' },
                    inner: null,
                    corners: true
                },
                none: { outer: null, inner: null, corners: false }
            };
            const selectedAppearance = appearances[style];
            if (!selectedAppearance) { return; }
            this.schema.border_style = style;

            if (this.schema.layout_profile !== 'predefined') {
                this.markDirty();
                return;
            }

            this.schema.ornamental_frames_mode = 'elements';
            this.schema.page = this.schema.page || {};
            this.schema.page.border_style = style;
            const getFrameRole = element => element.styles?.ornamental_frame_role
                || (element.id || '').match(/-frame-(outer|inner|corner)(?:-|$)/)?.[1]
                || null;

            let frames = this.elements.filter(element => element.type === 'shape' && getFrameRole(element));
            let outer = frames.find(element => getFrameRole(element) === 'outer');

            if (style !== 'none' && !outer) {
                const insetX = 6 / this.pageWidthMm * 100;
                const insetY = 6 / this.pageHeightMm * 100;
                outer = this.createElement('shape', {
                    name: 'Marco exterior',
                    shape: 'rectangle',
                    x: insetX,
                    y: insetY,
                    width: 100 - insetX * 2,
                    height: 100 - insetY * 2,
                    z_index: 1,
                    styles: { fill: 'transparent', border_radius: 0, ornamental_frame_role: 'outer' }
                });
                this.elements.push(outer);
                frames.push(outer);
            }

            let inner = frames.find(element => getFrameRole(element) === 'inner');
            if (style !== 'none' && selectedAppearance.inner && outer && !outer.is_locked && !inner) {
                const insetX = 3.2 / this.pageWidthMm * 100;
                const insetY = 3.2 / this.pageHeightMm * 100;
                inner = this.createElement('shape', {
                    name: 'Filete interior',
                    shape: 'rectangle',
                    x: Number(outer.x) + insetX,
                    y: Number(outer.y) + insetY,
                    width: Number(outer.width) - insetX * 2,
                    height: Number(outer.height) - insetY * 2,
                    z_index: 1,
                    styles: { fill: 'transparent', border_radius: 0, ornamental_frame_role: 'inner' }
                });
                this.elements.push(inner);
                frames.push(inner);
            }

            if (style === 'decorative-corners' && outer && !outer.is_locked) {
                const lengthX = 7 / this.pageWidthMm * 100;
                const lengthY = 7 / this.pageHeightMm * 100;
                const thicknessX = 0.8 / this.pageWidthMm * 100;
                const thicknessY = 0.8 / this.pageHeightMm * 100;
                const right = Number(outer.x) + Number(outer.width);
                const bottom = Number(outer.y) + Number(outer.height);
                const cornerSegments = [
                    ['top-left-horizontal', outer.x, outer.y, lengthX, thicknessY],
                    ['top-left-vertical', outer.x, outer.y, thicknessX, lengthY],
                    ['top-right-horizontal', right - lengthX, outer.y, lengthX, thicknessY],
                    ['top-right-vertical', right - thicknessX, outer.y, thicknessX, lengthY],
                    ['bottom-left-horizontal', outer.x, bottom - thicknessY, lengthX, thicknessY],
                    ['bottom-left-vertical', outer.x, bottom - lengthY, thicknessX, lengthY],
                    ['bottom-right-horizontal', right - lengthX, bottom - thicknessY, lengthX, thicknessY],
                    ['bottom-right-vertical', right - thicknessX, bottom - lengthY, thicknessX, lengthY]
                ];

                cornerSegments.forEach(([corner, x, y, width, height]) => {
                    let element = frames.find(item => getFrameRole(item) === 'corner' && item.styles?.ornamental_frame_corner === corner);
                    if (element?.is_locked) { return; }
                    if (!element) {
                        element = this.createElement('shape', {
                            name: 'Esquina decorativa',
                            shape: 'rectangle',
                            z_index: 1,
                            styles: { ornamental_frame_role: 'corner', ornamental_frame_corner: corner }
                        });
                        this.elements.push(element);
                        frames.push(element);
                    }
                    Object.assign(element, { x, y, width, height, is_visible: true });
                    element.styles = {
                        ...element.styles,
                        fill: this.schema.secondary_color || '#d4af37',
                        border_color: this.schema.secondary_color || '#d4af37',
                        border_width: 0,
                        border_style: 'solid',
                        ornamental_frame_role: 'corner',
                        ornamental_frame_corner: corner
                    };
                });
            }

            frames.forEach(element => {
                if (element.is_locked) { return; }
                const role = getFrameRole(element);
                if (role === 'corner') {
                    element.is_visible = style !== 'none' && selectedAppearance.corners;
                    return;
                }
                const appearance = selectedAppearance[role];
                element.is_visible = style !== 'none' && Boolean(appearance);
                if (!appearance) { return; }
                element.styles = {
                    ...element.styles,
                    ...appearance,
                    fill: 'transparent',
                    ornamental_frame_role: role
                };
            });

            this.markDirty();
        },
        setPageBackgroundColor(color) {
            if (!/^#[0-9a-f]{6}$/i.test(String(color))) { return; }
            this.schema.page = this.schema.page || {};
            this.schema.page.background_color = color.toLowerCase();
            this.schema.page.background_asset_id = null;
            this.markDirty();
        },
        getAutoFitRole(element) {
            const content = `${element.name || ''} ${element.content || ''}`.toLowerCase();
            if (element.type === 'header_title') { return 'header'; }
            if (element.type === 'header_subtitle' || /subt[ií]tulo|subtitle/.test(content)) { return 'subtitle'; }
            if (element.layout_role === 'header' || element.data_field === 'header' || /universidad|facultad|vicedecanato|institucion\.nombre|facultad\.nombre/.test(content)) { return 'header'; }
            if (['certificate_type', 'award'].includes(element.type) || /certificado\.tipo|tipo de certificado|t[ií]tulo principal|certificate title/.test(content)) { return 'certificate'; }
            if (/se otorga|se confiere|otorga a|introducci[oó]n/.test(content)) { return 'intro'; }
            if (['beneficiary_name'].includes(element.type) || /beneficiario\.nombre|nombre del beneficiario/.test(content)) { return 'beneficiary'; }
            if (['beneficiary_document'].includes(element.type) || /beneficiario\.documento|documento del beneficiario/.test(content)) { return 'document'; }
            if (['body_text'].includes(element.type) || /actividad\.nombre|participaci[oó]n/.test(content)) { return 'body'; }
            if (['activity_dates', 'metadata_code'].includes(element.type) || /lugar_fecha_emision|fecha de emisi[oó]n/.test(content)) { return 'date'; }

            return 'other';
        },
        resolveContentOverlaps(movableElements = [], protectedElements = []) {
            const excludedTypes = new Set(['shape', 'watermark', 'background']);
            const movableIds = new Set(movableElements.map(element => element.id));
            const fixed = this.elements
                .filter(element => !movableIds.has(element.id) && element.is_visible !== false && !excludedTypes.has(element.type) && !this.isLineType(element.type));
            const elements = movableElements
                .filter(element => element.is_visible !== false && !excludedTypes.has(element.type) && !this.isLineType(element.type))
                .sort((first, second) => Number(second.is_locked) - Number(first.is_locked) || Number(first.y) - Number(second.y));
            const placed = [...fixed];
            const marginX = this.referenceMarginMm / this.pageWidthMm * 100;
            const marginY = this.referenceMarginMm / this.pageHeightMm * 100;
            const gapX = 2 / this.pageWidthMm * 100;
            const gapY = 2 / this.pageHeightMm * 100;
            const overlaps = (first, second) => first.x < Number(second.x) + Number(second.width) - 0.01 && first.x + first.width > Number(second.x) + 0.01 && first.y < Number(second.y) + Number(second.height) - 0.01 && first.y + first.height > Number(second.y) + 0.01;

            elements.forEach(element => {
                if (!placed.some(other => overlaps(element, other))) {
                    placed.push(element);
                    return;
                }
                if (element.is_locked) { placed.push(element); return; }

                const originalX = Number(element.x) || 0;
                const originalY = Number(element.y) || 0;
                const maxX = 100 - marginX - element.width;
                const maxY = 100 - marginY - element.height;
                if (maxX < marginX || maxY < marginY) {
                    this.previewNotice = 'No hay espacio libre suficiente para adaptar todos los elementos sin mover los bloqueados.';
                    placed.push(element);
                    return;
                }
                const candidates = new Map();
                const xPositions = [originalX, marginX, maxX];
                const yPositions = [originalY, marginY, maxY];
                placed.forEach(other => {
                    xPositions.push(Number(other.x) - element.width - gapX, Number(other.x) + Number(other.width) + gapX);
                    yPositions.push(Number(other.y) - element.height - gapY, Number(other.y) + Number(other.height) + gapY);
                });

                xPositions.map(value => round(clamp(value, marginX, maxX))).forEach(x => {
                    yPositions.map(value => round(clamp(value, marginY, maxY))).forEach(y => {
                        const candidate = { ...element, x, y };
                        if (placed.some(other => overlaps(candidate, other))) { return; }
                        const distance = ((x - originalX) * this.pageWidthMm) ** 2 + ((y - originalY) * this.pageHeightMm) ** 2;
                        candidates.set(`${x}:${y}`, { x, y, distance });
                    });
                });

                const nearest = [...candidates.values()].sort((first, second) => first.distance - second.distance)[0];
                if (nearest) {
                    element.x = nearest.x;
                    element.y = nearest.y;
                } else {
                    this.previewNotice = 'No hay espacio libre suficiente para adaptar todos los elementos sin mover los bloqueados.';
                }
                placed.push(element);
            });

            const protectedOverlap = protectedElements.some(element => this.elements.some(other =>
                other.id !== element.id
                && other.is_visible !== false
                && !excludedTypes.has(other.type)
                && !this.isLineType(other.type)
                && overlaps(element, other)
            ));
            if (protectedOverlap) {
                this.previewNotice = 'No hay espacio libre suficiente para acomodar todos los elementos sin mover los bloqueados o las posiciones manuales.';
            }
        },
        arrangeAssetGroup(group, region, signatures) {
            if (!group.length) { return; }
            const columns = signatures ? this.signatureColumns(group.length) : group.length;
            const rows = Math.ceil(group.length / columns);
            const gap = signatures ? 8 / this.pageWidthMm * 100 : 0;
            const rowHeight = region.height / rows;
            const maxRowWidth = Math.max(...Array.from({ length: rows }, (_, row) => {
                const rowItems = group.slice(row * columns, (row + 1) * columns);
                return rowItems.reduce((sum, element) => sum + Math.max(0.1, Number(element.width) || 1), 0) + gap * Math.max(0, rowItems.length - 1);
            }));
            const maxHeight = Math.max(...group.map(element => Math.max(0.1, Number(element.height) || 1)));
            const maxWidth = region.width - gap * Math.max(0, columns - 1);
            const scale = Math.min(1, maxWidth / maxRowWidth, rowHeight * 0.82 / maxHeight);

            for (let row = 0; row < rows; row++) {
                const start = row * columns;
                const rowItems = group.slice(start, start + columns);
                const widths = rowItems.map(element => Math.max(0.1, Number(element.width) || 1) * scale);
                const heights = rowItems.map(element => Math.max(0.1, Number(element.height) || 1) * scale);
                const totalWidth = widths.reduce((sum, width) => sum + width, 0);
                const spacing = signatures
                    ? gap
                    : (rowItems.length > 1 ? (region.width - totalWidth) / (rowItems.length - 1) : 0);
                const rowWidth = totalWidth + spacing * Math.max(0, rowItems.length - 1);
                let x = region.x + (region.width - rowWidth) / 2;

                rowItems.forEach((element, index) => {
                    const height = heights[index];
                    Object.assign(element, {
                        x: round(x),
                        y: round(region.y + row * rowHeight + (rowHeight - height) / 2),
                        width: round(widths[index]),
                        height: round(height),
                    });
                    x += widths[index] + spacing;
                });
            }
        },
        openVersionDialog() {
            if (this.isSaving) { return; }
            this.showVersionDialog = true;
            this.nextRender(() => (this.$refs?.versionSummary || this.$refs?.versionDialog)?.focus());
        },
        trapVersionFocus(event) {
            const dialog = this.$refs?.versionDialog;
            if (!this.showVersionDialog || !dialog || event.key !== 'Tab') { return; }
            const controls = [...dialog.querySelectorAll('a[href], button, input, textarea, select, [tabindex]')]
                .filter(element => !element.disabled && element.tabIndex >= 0 && element.getClientRects().length);
            const first = controls[0];
            const last = controls.at(-1);
            if (!first) { event.preventDefault(); dialog.focus(); return; }
            if (event.shiftKey && (document.activeElement === first || !dialog.contains(document.activeElement))) {
                event.preventDefault(); last.focus();
            } else if (!event.shiftKey && (document.activeElement === last || !dialog.contains(document.activeElement))) {
                event.preventDefault(); first.focus();
            }
        },
        closeVersionDialog() {
            if (!this.showVersionDialog) { return; }
            this.showVersionDialog = false;
            this.nextRender(() => (document.getElementById('studio-version-trigger') || this.$refs?.versionButton)?.focus());
        },
        confirmLeave(event) {
            if (event?.ctrlKey || event?.metaKey || event?.shiftKey || (event?.button !== undefined && event.button !== 0)) { return true; }
            this.refreshDirtyState();
            if (this.isDirty && !this.isSaving && !window.confirm('Tiene cambios sin guardar. ¿Desea salir del diseñador y descartarlos?')) {
                event?.preventDefault();
                return false;
            }
            allowNavigation = true;
            return true;
        },
        async previewPdf() {
            this.refreshDirtyState();
            if (this.isGeneratingPdf || this.isRestoringDraft) { return false; }
            if (this.sampleError) { this.previewNotice = this.sampleError; return false; }
            if (!this.previewPdfUrl) { this.previewNotice = 'La vista previa PDF no está disponible para esta plantilla.'; return false; }
            this.previewNotice = '';
            this.showPdfPreview = true;
            this.isGeneratingPdf = true;
            this.pdfPreviewStartedAt = window.performance?.now?.() ?? Date.now();
            this.pdfPreviewMetrics = { preparation: null, generation: null, transfer: null, display: null };
            const requestStartedAt = window.performance?.now?.() ?? Date.now();
            this.pdfAbortController = typeof AbortController === 'undefined' ? null : new AbortController();
            const sample = {
                certificate_type_id: this.selectedSampleType ? this.sampleTypeId : '',
                score: this.sampleSupportsScore ? (this.sampleData.score ?? '') : '',
                score_label: this.sampleSupportsScore ? this.sampleData.scoreLabel : '',
                beneficiary_registration_number: this.sampleData.beneficiaryRegistrationNumber,
                validity_type: this.sampleData.validityType,
                issue_date: this.sampleIssueDate,
                expiration_date: this.sampleData.validityType === 'permanent' ? '' : this.sampleExpirationDate,
                schema_json: JSON.stringify(this.buildSchemaForSubmission()),
            };
            try {
                const response = await window.fetch(this.previewPdfUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/pdf, application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify(sample),
                    credentials: 'same-origin',
                    ...(this.pdfAbortController ? { signal: this.pdfAbortController.signal } : {}),
                });
                const headersReceivedAt = window.performance?.now?.() ?? Date.now();
                if (!response.ok) {
                    let message = 'No fue posible generar la vista previa PDF.';
                    try {
                        const failure = await response.json();
                        message = failure.message || Object.values(failure.errors || {}).flat()[0] || message;
                    } catch (error) {
                        if (error.name !== 'SyntaxError') { throw error; }
                    }
                    throw new Error(message);
                }
                const contentType = response.headers?.get?.('content-type') || '';
                if (!contentType.includes('application/pdf')) {
                    throw new Error('El servidor no devolvió un documento PDF.');
                }
                const serverTiming = response.headers?.get?.('server-timing') || '';
                const timings = Object.fromEntries([...serverTiming.matchAll(/([a-z_-]+);dur=([\d.]+)/gi)].map(([, name, duration]) => [name.toLowerCase(), Number(duration)]));
                const blob = await response.blob();
                const blobReadyAt = window.performance?.now?.() ?? Date.now();
                if (!this.showPdfPreview) { return false; }
                this.pdfPreviewMetrics = {
                    preparation: timings.preparation ?? null,
                    generation: timings.generation ?? null,
                    transfer: Math.max(0, blobReadyAt - headersReceivedAt),
                    display: null,
                };
                const nextObjectUrl = window.URL.createObjectURL(blob);
                const previousObjectUrl = this.previewPdfObjectUrl;
                this.previewPdfObjectUrl = nextObjectUrl;
                this.pdfPreviewAssignedAt = window.performance?.now?.() ?? Date.now();
                this.isGeneratingPdf = false;
                this.pdfAbortController = null;
                if (previousObjectUrl) { window.URL.revokeObjectURL(previousObjectUrl); }
                this.pdfPreviewMetrics.request = Math.max(0, blobReadyAt - requestStartedAt);
                return true;
            } catch (error) {
                if (error.name === 'AbortError') { return false; }
                this.previewNotice = error.message || 'No fue posible generar la vista previa PDF.';
                return false;
            } finally {
                this.isGeneratingPdf = false;
                this.pdfAbortController = null;
            }
        },
        markPdfDisplayed() {
            if (!this.previewPdfObjectUrl || this.pdfPreviewAssignedAt === null) { return; }
            const now = window.performance?.now?.() ?? Date.now();
            this.pdfPreviewMetrics.display = Math.max(0, now - this.pdfPreviewAssignedAt);
        },
        closePdfPreview() {
            this.showPdfPreview = false;
            this.pdfAbortController?.abort();
            this.pdfAbortController = null;
            const frame = this.$refs?.pdfFrame;
            if (frame) { frame.src = 'about:blank'; }
            if (this.previewPdfObjectUrl) {
                window.URL.revokeObjectURL(this.previewPdfObjectUrl);
                this.previewPdfObjectUrl = '';
            }
            this.pdfPreviewAssignedAt = null;
        },
        buildSchemaForSubmission(documentState = this.getDocumentState()) {
            const schema = clone(documentState.schema);
            schema.elements = clone(documentState.elements);
            for (const element of schema.elements) {
                delete element._studioAdded;
                delete element._studioGeometryManual;
                for (const property of ['font_size', 'font_weight', 'font_style', 'text_align', 'text_color', 'font_family', 'line_height', 'letter_spacing', 'text_transform', 'object_fit']) {
                    if (element.styles?.[property] !== undefined) { delete element[property]; }
                }
            }
            schema.page = {
                ...(schema.page || {}),
                paper_format: documentState.paperFormat,
                orientation: documentState.orientation,
                width_mm: documentState.orientation === 'portrait'
                    ? (this.paperFormats[documentState.paperFormat] || this.paperFormats.a4).width_mm
                    : (this.paperFormats[documentState.paperFormat] || this.paperFormats.a4).height_mm,
                height_mm: documentState.orientation === 'portrait'
                    ? (this.paperFormats[documentState.paperFormat] || this.paperFormats.a4).height_mm
                    : (this.paperFormats[documentState.paperFormat] || this.paperFormats.a4).width_mm,
            };
            return schema;
        },
        persistedDocumentSnapshot(snapshot = this.serializeDocument()) {
            const state = JSON.parse(snapshot);
            const schema = this.buildSchemaForSubmission(state);
            schema.layout_version = 2;
            return stable({
                name: state.name,
                category: state.category,
                description: state.description,
                orientation: state.orientation,
                paperFormat: state.paperFormat,
                schema,
            });
        },
        createNewVersion() {
            if (this.isSaving || this.isAutoSaving || this.isRestoringDraft || this.isConflict) { return false; }
            clearTimeout(autoSaveTimer);
            autoSaveTimer = null;
            this.flushHistory();
            if (!String(this.name).trim() || this.name.length > 150 || !String(this.category).trim() || this.category.length > 60 || this.description.length > 255 || this.versionChangeSummary.length > 255) {
                this.previewNotice = 'Revise el nombre, la categoría y la descripción. El resumen de versión admite hasta 255 caracteres.';
                return false;
            }
            const form = document.getElementById('studioForm');
            const schemaInput = document.getElementById('schemaJsonInput');
            const versionInput = document.getElementById('createNewVersionInput');
            const summaryInput = document.getElementById('changeSummaryInput');
            const revisionInput = document.getElementById('expectedRevisionInput');
            if (!form || !schemaInput || !versionInput || !summaryInput || !revisionInput) {
                this.previewNotice = 'No se pudo preparar el formulario. Sus cambios siguen disponibles en el diseñador.';
                return false;
            }
            if (typeof form.reportValidity === 'function' && !form.reportValidity()) { return false; }
            schemaInput.value = JSON.stringify(this.buildSchemaForSubmission());
            versionInput.value = '1';
            summaryInput.value = this.versionChangeSummary.trim();
            revisionInput.value = this.baseRevision;
            for (const property of ['name', 'category', 'orientation', 'paper_format', 'description']) {
                const stateProperty = property === 'paper_format' ? 'paperFormat' : property;
                const input = form.querySelector?.(`[name="${property}"]`);
                if (input) { input.value = this[stateProperty]; }
            }
            if (!this.isOnline()) {
                this.saveStatus = 'offline-pending';
                this.isSaving = true;
                this.previewNotice = 'Crear una nueva versión requiere conexión. El borrador se conservará localmente.';
                this.saveSubmission = this.writeLocalDraft().finally(() => { this.isSaving = false; });
                return false;
            }
            this.isSaving = true;
            this.saveStatus = 'saving';
            this.previewNotice = '';
            this.saveSubmission = this.writeLocalDraft().then(() => {
                try { form.submit(); }
                catch (error) {
                    this.isSaving = false;
                    this.saveStatus = 'error';
                    this.previewNotice = error.message || 'No fue posible enviar el diseño. Intente guardarlo de nuevo.';
                }
            });
            return true;
        }
    };
}
</script>
