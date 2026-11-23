import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const certificateTypes = [
    { id: 21, code: 'calificacion-especial', name: 'Certificado de Calificación Especial', has_score: true, min_passing_score: 95, score_scale: 'Sobre 100 puntos', validity_mode: 'years', default_validity_years: 5 },
    { id: 22, code: 'asistencia', name: 'Certificado de Asistencia', has_score: false, validity_mode: 'years', default_validity_years: 3 },
    { id: 23, code: 'reconocimiento', name: 'Certificado de Reconocimiento', has_score: false, validity_mode: 'permanent', default_validity_years: null },
];

test('los tipos registrados aportan nombre, nota mínima y vigencia a la muestra sin cambiar la plantilla', () => {
    const { studio } = createStudio({ certificateTypes, sampleIssueDate: '2026-10-29' });
    assert.equal(studio.selectedSampleType.id, 21);
    assert.equal(studio.sampleData.certificateType, 'Certificado de Calificación Especial');
    assert.equal(studio.sampleData.score, 95);
    assert.equal(studio.sampleIsPassing, true);
    assert.equal(studio.sampleExpirationDate, '2031-10-29');
    assert.equal(studio.isDirty, false);
    assert.equal(studio.undoStack.length, 1);
    assert.equal('sampleTypeId' in studio.getDocumentState(), false);
});

test('un tipo sin nota elimina puntajes de muestra y el permanente no inventa vencimiento', () => {
    const { studio } = createStudio({ certificateTypes });
    studio.sampleData.scoreLabel = 'Distinción';
    studio.sampleTypeId = '23';
    studio.selectSampleType();
    assert.equal(studio.sampleHasScore, false);
    assert.equal(studio.sampleData.score, '');
    assert.equal(studio.sampleData.expirationDate, '');
    assert.equal(studio.interpolateText('{{certificado.puntaje}}|{{certificado.mencion}}|{{certificado.fecha_vencimiento}}'), '||');
    assert.equal(studio.isDirty, false);
});

test('la nota cero y una mención se prueban sin alterar la aprobación mínima ni el documento', async () => {
    const { studio, fetchRequests } = createStudio({ certificateTypes });
    await studio.draftReady;
    studio.sampleData.score = '0';
    studio.sampleData.scoreLabel = 'Requiere refuerzo';
    assert.equal(studio.sampleHasScore, true);
    assert.equal(studio.sampleIsPassing, false);
    assert.equal(studio.interpolateText('{{certificado.puntaje}}'), '0');
    assert.equal(await studio.previewPdf(), true);
    const request = fetchRequests[0];
    const payload = JSON.parse(request.init.body);
    assert.equal(request.init.method, 'POST');
    assert.equal(payload.score, '0');
    assert.equal(payload.score_label, 'Requiere refuerzo');
    assert.equal(payload.certificate_type_id, '21');
    assert.ok(payload.schema_json.includes('"elements"'));
    assert.equal(studio.isDirty, false);
});

test('la muestra valida puntaje y fecha personalizada antes de generar un PDF', async () => {
    const { studio, fetchRequests } = createStudio({ certificateTypes, sampleIssueDate: '2026-10-29' });
    await studio.draftReady;
    studio.sampleData.score = '101';
    assert.equal(await studio.previewPdf(), false);
    studio.sampleData.score = '';
    studio.sampleData.validityType = 'custom';
    studio.sampleExpirationDate = '2026-10-28';
    studio.updateSampleDates();
    assert.equal(await studio.previewPdf(), false);
    studio.sampleExpirationDate = '2027-01-01';
    studio.updateSampleDates();
    assert.equal(await studio.previewPdf(), true);
    assert.equal(JSON.parse(fetchRequests[0].init.body).expiration_date, '2027-01-01');
    assert.equal(studio.validSampleDate('2026-02-30'), false);
    assert.equal(studio.validSampleDate('2028-02-29'), true);
});

test('una calificación cualitativa sin puntaje muestra la mención sin inventar unidades', () => {
    const { studio } = createStudio({ certificateTypes });
    studio.sampleData.score = '';
    studio.sampleData.scoreLabel = 'Excelente';
    studio.addCertificateField('qualification');
    assert.equal(studio.interpolateText(studio.selectedElement.content), 'Calificación: Excelente');
    assert.equal(studio.isElementVisible(studio.selectedElement), true);
});

test('las reglas de visibilidad distinguen nota, vigencia y ocultamiento manual', () => {
    const { studio } = createStudio({ certificateTypes });
    const scored = element({ visibility_rule: 'with_score' });
    const permanent = element({ visibility_rule: 'permanent' });
    const temporal = element({ visibility_rule: 'temporary' });
    assert.equal(studio.isElementVisible(scored), true);
    assert.equal(studio.isElementVisible(temporal), true);
    assert.equal(studio.isElementVisible(permanent), false);
    studio.sampleTypeId = '23';
    studio.selectSampleType();
    assert.equal(studio.isElementVisible(scored), false);
    assert.equal(studio.isElementVisible(temporal), false);
    assert.equal(studio.isElementVisible(permanent), true);
    studio.showConditionalElements = true;
    assert.equal(studio.isElementVisible(scored), true);
    assert.equal(studio.isElementVisible(element({ visibility_rule: 'with_score', is_visible: false })), false);
});

test('insertar calificación conserva el diseño previo, evita duplicados y permite deshacer', () => {
    const { studio } = createStudio({ certificateTypes });
    const original = JSON.stringify(studio.elements[0]);
    studio.addCertificateField('qualification');
    assert.equal(studio.elements.length, 2);
    const qualification = studio.elements[1];
    assert.equal(qualification.type, 'text');
    assert.equal(qualification.visibility_rule, 'with_score');
    assert.match(qualification.content, /certificado.puntaje/);
    assert.equal(JSON.stringify(studio.elements[0]), original);
    assertInsideSheet(qualification);
    studio.addCertificateField('qualification');
    assert.equal(studio.elements.length, 2);
    studio.undo();
    assert.equal(studio.elements.length, 1);
    assert.equal(studio.isDirty, false);
});

test('la inserción reconoce variables heredadas y no mueve ni desbloquea bloques existentes', () => {
    const original = element({ content: 'Nota: {{ certificado.calificacion }}', is_locked: true });
    const { studio } = createStudio({ initialElements: [original] });
    assert.equal(studio.hasAcademicField('qualification'), true);
    studio.addCertificateField('qualification');
    assert.equal(studio.elements.length, 1);
    assert.equal(studio.selectedId, original.id);
    assert.equal(studio.elements[0].is_locked, true);
    assert.equal(studio.isDirty, false);
});

test('el editor conserva exactamente las llaves y nombres de las variables existentes', () => {
    const source = 'A nombre: {{ beneficiario.nombre }} y código {{dato.legacy}}';
    const { studio } = createStudio();
    const segments = studio.tokenSegments(source);
    const editor = { childNodes: segments.map(segment => segment.type === 'variable'
        ? { nodeType: 1, dataset: { templateToken: segment.value }, childNodes: [] }
        : { nodeType: 3, nodeValue: segment.value }) };

    assert.deepEqual(JSON.parse(JSON.stringify(segments.map(segment => segment.value))), ['A nombre: ', '{{ beneficiario.nombre }}', ' y código ', '{{dato.legacy}}']);
    assert.equal(studio.serializeTokenEditor(editor), source);
});

test('reemplazar una selección que contiene una variable protegida se cancela', () => {
    const { studio, window } = createStudio();
    const token = {};
    const range = { collapsed: false, intersectsNode: node => node === token };
    studio.$refs.tokenEditor = { querySelectorAll: () => [token] };
    window.getSelection = () => ({ rangeCount: 1, getRangeAt: () => range });
    let prevented = false;

    studio.protectTemplateTokens({ inputType: 'insertText', preventDefault() { prevented = true; } });

    assert.equal(prevented, true);
});

test('el nuevo bloque de firma manuscrita no selecciona ni guarda imágenes de firma', () => {
    const { studio } = createStudio({ assets: { signatures: [{ id: 9, category: 'signature', url: '/firma.png' }] } });

    studio.addSignatureBlock();

    assert.equal(studio.selectedElement.type, 'signature_block');
    assert.equal(studio.selectedElement.manual_signature, true);
    assert.equal(studio.selectedElement.content, 'Nombre de la autoridad');
    assert.equal(studio.selectedElement.subtitle, 'Cargo de la autoridad');
    assert.equal('asset_id' in studio.selectedElement, false);
    assert.equal('asset_url' in studio.selectedElement, false);
});

test('un lienzo ocupado muestra aviso y no superpone automáticamente un bloque académico', () => {
    const { studio } = createStudio({ initialElements: [element({ x: 0, y: 0, width: 100, height: 100 })] });
    studio.addCertificateField('qualification');
    assert.equal(studio.elements.length, 1);
    assert.match(studio.previewNotice, /espacio libre/);
    assert.equal(studio.isDirty, false);
});

test('calificación, mención y vigencia comparten el espacio libre inferior sin superponerse', () => {
    const { studio } = createStudio({ initialElements: [element({ id: 'body', x: 8, y: 0, width: 84, height: 82 }), element({ id: 'qr', type: 'qr', x: 73, y: 82, width: 20, height: 12 })] });
    for (const field of ['qualification', 'mention', 'validity']) { studio.addCertificateField(field); }
    const blocks = studio.elements.filter(item => item.data_field);
    assert.equal(blocks.length, 3);
    for (const block of blocks) {
        assertInsideSheet(block);
        for (const other of studio.elements.filter(item => item.id !== block.id)) {
            assert.equal(block.x < other.x + other.width && block.x + block.width > other.x && block.y < other.y + other.height && block.y + block.height > other.y, false);
        }
    }
});

test('los seis campos académicos se insertan en una plantilla con el pie ocupado sin mover su composición', async () => {
    const presetElements = [
        element({ id: 'marco-ornamental', type: 'shape', shape: 'rectangle', x: 2, y: 2, width: 96, height: 96, styles: { fill: 'transparent', border_width: 2 } }),
        element({ id: 'marco-superior', type: 'shape', x: 0, y: 0, width: 100, height: 4 }),
        element({ id: 'composicion-principal', type: 'text', x: 0, y: 33, width: 100, height: 67 }),
    ];
    const { studio, fetchRequests } = createStudio({ initialElements: presetElements });
    await studio.draftReady;
    const originalComposition = JSON.stringify(studio.elements);
    const fields = ['qualification', 'mention', 'validity', 'expiration', 'modality', 'role'];

    for (const field of fields) {
        studio.addCertificateField(field);
        assert.equal(studio.selectedElement.data_field, field);
        assertInsideSheet(studio.selectedElement);
        for (const original of presetElements.filter(item => item.id !== 'marco-ornamental')) {
            const overlapsOriginal = studio.selectedElement.x < original.x + original.width
                && studio.selectedElement.x + studio.selectedElement.width > original.x
                && studio.selectedElement.y < original.y + original.height
                && studio.selectedElement.y + studio.selectedElement.height > original.y;
            assert.equal(overlapsOriginal, false, `${field} no debe cubrir ${original.id}`);
        }
    }

    assert.equal(JSON.stringify(studio.elements.slice(0, presetElements.length)), originalComposition);
    assert.equal(new Set(studio.elements.filter(item => item.data_field).map(item => item.data_field)).size, 6);
    studio.selectElement(studio.elements.find(item => item.data_field === 'qualification').id);
    studio.selectedElement.x += 1;
    studio.selectedElement.width -= 2;
    studio.markElementGeometryManual(studio.selectedElement);
    await studio.autoSave();

    const schema = JSON.parse(JSON.parse(fetchRequests[0].init.body).schema_json);
    assert.equal(schema.elements.filter(item => item.data_field).length, 6);
    assert.equal(schema.elements.find(item => item.data_field === 'qualification').width, studio.selectedElement.width);
});

test('el formulario guarda la regla de visibilidad y nunca guarda los ejemplos de notas', async () => {
    const { studio, fetchRequests } = createStudio({ certificateTypes });
    await studio.draftReady;
    studio.addCertificateField('expiration');
    studio.sampleData.score = 88;
    await studio.autoSave();
    const schema = JSON.parse(JSON.parse(fetchRequests[0].init.body).schema_json);
    assert.equal(schema.elements[1].visibility_rule, 'temporary');
    assert.equal(schema.elements[1].data_field, 'expiration');
    assert.match(schema.elements[1].content, /certificado.fecha_vencimiento/);
    assert.equal('sampleData' in schema, false);
    assert.equal('certificateTypes' in schema, false);
});

const controllerPath = new URL('../../resources/views/templates/studio-controller.blade.php', import.meta.url);
const designerPath = new URL('../../resources/views/templates/designer.blade.php', import.meta.url);
const paperFormats = {
    a4: { name: 'A4', width_mm: 210, height_mm: 297 },
    letter: { name: 'Carta', width_mm: 215.9, height_mm: 279.4 },
    oficio: { name: 'Oficio', width_mm: 216, height_mm: 330 },
    legal: { name: 'Legal', width_mm: 215.9, height_mm: 355.6 },
};

for (const [paperFormat, paper] of Object.entries(paperFormats)) {
  for (const orientation of ['landscape', 'portrait']) {
    test(`ampliar el QR a 40 mm en ${orientation} conserva su proporción y permite deshacer`, () => {
        const qr = element({ id: 'qr', type: 'qr', x: 75, y: 65, width: 12, height: 18 });
        const { studio } = createStudio({ orientation, paperFormat, paperFormats, initialSchema: { page: { paper_format: paperFormat, orientation, width_mm: paper.width_mm, height_mm: paper.height_mm } }, initialElements: [qr, element()] });
        studio.selectElement('qr');
        const original = studio.serializeDocument();

        studio.resizeQr(40);

        assert.equal(studio.qrSizeMm(), 40);
        const pageWidth = orientation === 'portrait' ? paper.width_mm : paper.height_mm;
        const pageHeight = orientation === 'portrait' ? paper.height_mm : paper.width_mm;
        assert.ok(Math.abs(studio.selectedElement.width * pageWidth / 100 - 40) < .04);
        assert.ok(Math.abs(studio.selectedElement.height * pageHeight / 100 * .7 - 40) < .04);
        assertInsideSheet(studio.selectedElement);
        assert.equal(studio.elements[1].x, 10);
        assert.equal(studio.isDirty, true);
        studio.undo();
        assert.equal(studio.serializeDocument(), original);
        studio.redo();
        assert.equal(studio.qrSizeMm(), 40);
    });
}
}

test('el QR nuevo mide 32 mm y su tamaño personalizado viaja en el formulario de la plantilla', async () => {
    const { studio, fetchRequests } = createStudio();
    await studio.draftReady;
    studio.addQrElement();
    assert.equal(studio.qrSizeMm(), 32);
    studio.resizeQr(40);

    await studio.autoSave();

    const schema = JSON.parse(JSON.parse(fetchRequests[0].init.body).schema_json);
    const qr = schema.elements.find(item => item.type === 'qr');
    assert.equal(studio.qrSizeMm(qr), 40);
    assert.equal(qr.width, studio.selectedElement.width);
    assert.equal(qr.height, studio.selectedElement.height);
    assert.equal(JSON.parse(fetchRequests[0].init.body).create_new_version, false);
});

test('el control QR respeta bloqueos, ignora valores inválidos y limita el tamaño al interior de la hoja', () => {
    const { studio } = createStudio({ initialElements: [element({ id: 'qr', type: 'qr_code', x: 95, y: 95, width: 5, height: 5, is_locked: true })] });
    studio.selectElement('qr');
    const locked = studio.serializeDocument();
    studio.resizeQr(40);
    assert.equal(studio.serializeDocument(), locked);
    studio.elements[0].is_locked = false;
    const unlocked = studio.serializeDocument();
    studio.resizeQr('');
    studio.resizeQr('invalid');
    assert.equal(studio.serializeDocument(), unlocked);
    studio.resizeQr(200);
    assert.equal(studio.qrSizeMm(), 60);
    assertInsideSheet(studio.selectedElement);
    studio.resizeQr(1);
    assert.equal(studio.qrSizeMm(), 20);
    assertInsideSheet(studio.selectedElement);
});

test('las franjas se guardan como formas editables y su inserción se deshace en un paso', () => {
    const { studio } = createStudio();
    const original = studio.serializeDocument();
    studio.addShape('bottom');
    const band = studio.selectedElement;
    assert.equal(band.type, 'shape');
    assert.equal(band.y + band.height, 100);
    assert.equal(band.width, 100);
    band.styles.fill = '#950d1f';
    band.rotation = 5;
    studio.markDirty();
    const saved = studio.buildSchemaForSubmission();
    assert.equal(saved.layout_version, 2);
    assert.equal(saved.elements.at(-1).styles.fill, '#950d1f');
    assert.equal(saved.elements.at(-1).rotation, 5);
    studio.undo();
    studio.undo();
    assert.equal(studio.serializeDocument(), original);
});

test('círculos y elipses mantienen geometrías distintas en ambos formatos', () => {
    for (const orientation of ['landscape', 'portrait']) {
        const { studio } = createStudio({ initialOrientation: orientation });
        studio.orientation = orientation;
        studio.addShape('circle');
        const circle = studio.selectedElement;
        assertInsideSheet(circle);
        assert.ok(Math.abs(circle.width * studio.canvasWidth - circle.height * studio.canvasHeight) < .01);
        studio.addShape('ellipse');
        const ellipse = studio.selectedElement;
        assertInsideSheet(ellipse);
        assert.equal(ellipse.shape, 'ellipse');
        assert.ok((ellipse.width * studio.canvasWidth) / (ellipse.height * studio.canvasHeight) > 2);
    }
});

test('el ajuste de un texto largo respeta el tamaño mínimo y no modifica la plantilla', () => {
    const text = element({ content: 'María Fernanda Rodríguez Quispe Mamani', width: 20, height: 3, styles: { font_size: 28, min_font_size: 14, fit_text: true } });
    const { studio } = createStudio({ initialElements: [text] });
    const original = studio.serializeDocument();
    assert.ok(studio.fittedFontSize(studio.elements[0]) < 28);
    assert.ok(studio.fittedFontSize(studio.elements[0]) >= 14);
    assert.equal(studio.serializeDocument(), original);
    studio.elements[0].styles.fit_text = false;
    assert.equal(studio.fittedFontSize(studio.elements[0]), 28);
});

test('autoajustar conserva geometría y estilos editados en vez de recuperar posiciones de preset', () => {
    const fixed = element({ id: 'fixed', is_locked: true });
    const edited = element({ id: 'el_beneficiary_name', x: 23, y: 57, width: 48, height: 6, styles: { font_size: 19, fit_text: false } });
    const { studio } = createStudio({ initialElements: [fixed, edited], layoutPresets: { portrait: { beneficiary: [10, 42, 80, 8.5, 26, 20] } } });
    const original = studio.serializeDocument();
    studio.autoAdaptLayout('portrait');
    assert.equal(studio.elements[0].x, fixed.x);
    assert.equal(studio.elements[0].y, fixed.y);
    assert.equal(studio.elements[1].x, 23);
    assert.equal(studio.elements[1].y, 57);
    assert.equal(studio.elements[1].width, 48);
    assert.equal(studio.elements[1].height, 6);
    assert.equal(studio.elements[1].styles.font_size, 19);
    assert.equal(studio.elements[1].styles.fit_text, false);
    studio.undo();
    assert.equal(studio.serializeDocument(), original);
});

test('autoajustar organiza por función los elementos nuevos de un lienzo en blanco', () => {
    const { studio } = createStudio({
        initialSchema: { layout_profile: 'blank', page: { paper_format: 'letter', orientation: 'portrait', width_mm: 215.9, height_mm: 279.4 } },
        initialElements: [], paperFormat: 'letter', paperFormats, orientation: 'portrait',
    });
    const additions = [
        element({ id: 'logo-a', type: 'logo', x: 8, y: 8, width: 12, height: 12 }),
        element({ id: 'logo-b', type: 'logo', x: 8, y: 8, width: 12, height: 12 }),
        element({ id: 'institution', type: 'text', content: 'UNIVERSIDAD MAYOR DE SAN ANDRÉS', width: 70, height: 5 }),
        element({ id: 'certificate-title', type: 'certificate_type', content: '{{certificado.tipo}}', width: 80, height: 8 }),
        element({ id: 'recipient', type: 'beneficiary_name', content: '{{beneficiario.nombre}}', width: 80, height: 8 }),
        element({ id: 'activity', type: 'body_text', content: 'Por su participación en {{actividad.nombre}}', width: 80, height: 12 }),
        element({ id: 'photo', type: 'image', x: 8, y: 8, width: 18, height: 22 }),
        element({ id: 'signature-a', type: 'signature_block', x: 35, y: 74, width: 30, height: 12 }),
        element({ id: 'signature-b', type: 'signature_block', x: 35, y: 74, width: 30, height: 12 }),
        element({ id: 'qr', type: 'qr', x: 82, y: 72, width: 10, height: 10 }),
    ];
    additions.forEach(item => studio.insertElement(item));

    studio.autoAdaptLayout();

    const byId = Object.fromEntries(studio.elements.map(item => [item.id, item]));
    assert.ok(byId['logo-a'].y < 10 && byId['logo-b'].y < 10);
    assert.ok(byId.photo.x > 70 && byId.photo.y < 25);
    assert.ok(byId.institution.y < byId['certificate-title'].y);
    assert.ok(byId['certificate-title'].y < byId.recipient.y);
    assert.ok(byId.recipient.y < byId.activity.y);
    assert.ok(byId['signature-a'].y > 70 && byId['signature-b'].y > 70);
    assert.ok(byId.qr.x > 75 && byId.qr.y > 75);
    for (const item of studio.elements) { assertInsideSheet(item); }
    assertNoOverlaps([byId['signature-a'], byId['signature-b'], byId.qr]);
});

test('autoajustar conserva las composiciones predefinidas y solo acomoda elementos agregados', () => {
    const original = element({ id: 'preset-title', x: 23, y: 29, width: 48, height: 8 });
    const { studio } = createStudio({ initialSchema: { preset_revision: 3, layout_profile: 'predefined' }, initialElements: [original] });
    const originalState = JSON.stringify(studio.elements[0]);

    studio.autoAdaptLayout();
    assert.equal(JSON.stringify(studio.elements[0]), originalState);
    assert.equal(studio.isDirty, false);

    const newQr = element({ id: 'new-qr', type: 'qr', x: 10, y: 20, width: 10, height: 10 });
    studio.insertElement(newQr);
    studio.autoAdaptLayout();

    assert.equal(JSON.stringify(studio.elements[0]), originalState);
    assert.ok(studio.elements[1].x > 75 && studio.elements[1].y > 75);
    assertInsideSheet(studio.elements[1]);
});

test('autoajustar respeta la posición manual asignada a un elemento nuevo', () => {
    const { studio } = createStudio({ initialSchema: { layout_profile: 'blank' }, initialElements: [] });
    const title = element({ id: 'manual-title', type: 'text', x: 10, y: 40, width: 70, height: 8 });
    studio.insertElement(title);
    title.x = 18;
    title.y = 32;
    studio.markElementGeometryManual(title);

    studio.autoAdaptLayout();

    assert.equal(title.x, 18);
    assert.equal(title.y, 32);
});

test('autoajustar conserva una posición manual superpuesta y avisa cuando no puede despejarla', () => {
    const fixed = element({ id: 'fixed-title', x: 18, y: 32, width: 70, height: 8, is_locked: true });
    const { studio } = createStudio({ initialElements: [fixed] });
    const manual = element({ id: 'manual-title', type: 'text', x: 18, y: 32, width: 70, height: 8, styles: { font_size: 19, color: '#123456' } });
    studio.insertElement(manual);
    studio.markElementGeometryManual(manual);
    const original = JSON.stringify({ x: manual.x, y: manual.y, width: manual.width, height: manual.height, styles: manual.styles });

    studio.autoAdaptLayout();

    assert.equal(JSON.stringify({ x: manual.x, y: manual.y, width: manual.width, height: manual.height, styles: manual.styles }), original);
    assert.match(studio.previewNotice, /posiciones manuales/);
});

test('autoajustar despeja textos superpuestos con el espacio disponible del papel actual', () => {
    const first = element({ id: 'first-text', type: 'text', x: 35, y: 38, width: 30, height: 8 });
    const second = element({ id: 'second-text', type: 'text', x: 35, y: 38, width: 30, height: 8 });
    const { studio } = createStudio({ paperFormat: 'legal', paperFormats, orientation: 'portrait', initialSchema: { layout_profile: 'blank', page: { paper_format: 'legal', orientation: 'portrait', width_mm: paperFormats.legal.width_mm, height_mm: paperFormats.legal.height_mm } }, initialElements: [] });
    studio.insertElement(first);
    studio.insertElement(second);

    studio.autoAdaptLayout('portrait');

    assert.equal(studio.orientation, 'portrait');
    assertInsideSheet(studio.elements[0]);
    assertInsideSheet(studio.elements[1]);
    assertNoOverlaps(studio.elements);
    assert.equal(studio.elements[1].width, second.width);
    assert.equal(studio.elements[1].height, second.height);
});

function createTimers() {
    let now = 0;
    let sequence = 0;
    const pending = new Map();

    return {
        setTimeout(callback, delay = 0) {
            const id = ++sequence;
            pending.set(id, { callback, due: now + Number(delay) });
            return id;
        },
        clearTimeout(id) { pending.delete(id); },
        advance(milliseconds) {
            const end = now + milliseconds;
            let entry;
            while ((entry = [...pending].filter(([, timer]) => timer.due <= end).sort((a, b) => a[1].due - b[1].due)[0])) {
                const [id, timer] = entry;
                pending.delete(id);
                now = timer.due;
                timer.callback();
            }
            now = end;
        },
        get now() { return now; },
        get size() { return pending.size; },
    };
}

function eventTarget() {
    const listeners = new Map();
    return {
        addEventListener(name, callback) {
            if (!listeners.has(name)) { listeners.set(name, new Set()); }
            listeners.get(name).add(callback);
        },
        removeEventListener(name, callback) { listeners.get(name)?.delete(callback); },
        dispatch(name, event) {
            for (const callback of listeners.get(name) || []) { callback(event); }
        },
        get listenerCount() { return [...listeners.values()].reduce((sum, set) => sum + set.size, 0); },
    };
}

function createIndexedDb() {
    const records = new Map();
    const database = {
        objectStoreNames: { contains: name => name === 'drafts' },
        createObjectStore() {},
        transaction() {
            const transaction = {};
            transaction.objectStore = () => ({
                get(key) {
                    return makeRequest(() => records.get(key), transaction);
                },
                put(value) {
                    return makeRequest(() => {
                        records.set(value.key, structuredClone(value));
                        return value.key;
                    }, transaction);
                },
                delete(key) {
                    return makeRequest(() => records.delete(key), transaction);
                },
            });
            return transaction;
        },
    };
    const makeRequest = (operation, transaction) => {
        const request = {};
        queueMicrotask(() => {
            try {
                request.result = operation();
                request.onsuccess?.();
                queueMicrotask(() => transaction.oncomplete?.());
            } catch (error) {
                request.error = error;
                request.onerror?.();
                transaction.onerror?.();
            }
        });
        return request;
    };
    return {
        records,
        open() {
            const request = {};
            queueMicrotask(() => {
                request.result = database;
                request.onupgradeneeded?.();
                request.onsuccess?.();
            });
            return request;
        },
    };
}

async function flushMicrotasks() {
    for (let index = 0; index < 40; index++) { await Promise.resolve(); }
}

function element(attributes = {}) {
    return {
        id: 'heading', type: 'text', name: 'Título', content: 'Contenido de prueba',
        x: 10, y: 10, width: 20, height: 10, z_index: 1,
        is_visible: true, is_locked: false, is_mandatory: false, styles: {},
        ...attributes,
    };
}

test('la galeria agrega, edita, guarda y conserva las 26 formas', async () => {
    const { studio, fetchRequests } = createStudio();
    const insertedIds = new Set();
    await studio.draftReady;

    for (const preset of studio.shapePresets) {
        const previousCount = studio.elements.length;
        studio.addShape(preset.id);
        const addedElement = studio.elements.at(-1);

        assert.equal(studio.elements.length, previousCount + 1, preset.id);
        assert.ok(addedElement.id, `${preset.id} debe tener identificador`);
        assert.equal(insertedIds.has(addedElement.id), false, `${preset.id} debe tener identificador único`);
        insertedIds.add(addedElement.id);
        assertInsideSheet(addedElement);
        assert.ok(addedElement.width > 0 && addedElement.height > 0, `${preset.id} debe tener dimensiones visibles`);
        assert.notEqual(studio.shapeGeometry(preset.shape).type, undefined, preset.id);
        assert.equal(studio.selectedElement.id, addedElement.id, `${preset.id} debe quedar seleccionada al insertarse`);

        const originalPosition = { x: addedElement.x, y: addedElement.y };
        const movementKey = addedElement.width >= 99
            ? (addedElement.y + addedElement.height >= 99 ? 'ArrowUp' : 'ArrowDown')
            : (addedElement.x + addedElement.width >= 99 ? 'ArrowLeft' : 'ArrowRight');
        studio.handleKeyDown({ key: movementKey, target: { tagName: 'CANVAS' }, preventDefault() {} });
        assert.ok(addedElement.x !== originalPosition.x || addedElement.y !== originalPosition.y, `${preset.id} debe poder moverse`);

        const originalSize = { width: addedElement.width, height: addedElement.height };
        const resizeEvent = pointer();
        studio.startResize(resizeEvent, addedElement.id);
        studio.handlePointerMove(pointer({
            clientX: resizeEvent.clientX + (addedElement.x + addedElement.width >= 99 ? -8 : 8),
            clientY: resizeEvent.clientY + (addedElement.y + addedElement.height >= 99 ? -8 : 8),
        }));
        studio.handlePointerUp(resizeEvent);
        assert.ok(addedElement.width !== originalSize.width || addedElement.height !== originalSize.height, `${preset.id} debe poder redimensionarse`);
        addedElement.styles.fill = '#123456';
        studio.markDirty();

        if (preset.id === 'decorative_line') {
            assert.equal(addedElement.type, 'divider');
        } else {
            assert.equal(addedElement.type, 'shape', preset.id);
            assert.equal(addedElement.shape, preset.shape, preset.id);
        }
    }

    await studio.autoSave();
    assert.equal(fetchRequests.length, 1);
    const submittedElements = JSON.parse(JSON.parse(fetchRequests[0].init.body).schema_json).elements;
    assert.equal(submittedElements.length, studio.shapePresets.length + 1);
    assert.equal(
        JSON.stringify(submittedElements.filter(item => item.type === 'shape').map(item => item.shape)),
        JSON.stringify(studio.shapePresets.filter(item => item.id !== 'decorative_line').map(item => item.shape)),
    );
    assert.equal(submittedElements.filter(item => item.type === 'divider').length, 1);
    assert.ok(submittedElements.filter(item => ['shape', 'divider'].includes(item.type)).every(item => item.styles.fill === '#123456'));
});

test('las 26 miniaturas tienen ramas SVG visibles y distintas por geometria', () => {
    const { studio } = createStudio();
    const designer = readFileSync(designerPath, 'utf8');
    const galleryStart = designer.indexOf('aria-label="Franjas y formas"');
    const galleryEnd = designer.indexOf('</section>', galleryStart);
    const gallery = designer.slice(galleryStart, galleryEnd);
    const polygonPoints = new Set();

    assert.equal(studio.shapePresets.length, 26);
    assert.equal(gallery.includes('<template x-if='), false, 'las miniaturas dentro de SVG usan nodos visibles directamente');
    assert.match(gallery, /<circle x-show="preset\.id === 'circle'/);
    assert.match(gallery, /<ellipse x-show="preset\.id === 'ellipse'/);
    assert.match(gallery, /<g x-show="preset\.id === 'decorative_line'/);

    const shapeCanvasStart = designer.indexOf('<template x-if="isShapeType(el.type)">');
    const shapeCanvasEnd = designer.indexOf('<!-- 4. SIGNATURE ELEMENT -->', shapeCanvasStart);
    const shapeCanvas = designer.slice(shapeCanvasStart, shapeCanvasEnd);
    assert.match(shapeCanvas, /<div class="h-full w-full pointer-events-none">\s*<template x-if="\['rect', 'ellipse'\]/, 'la rama Alpine de formas debe tener una sola raiz renderizable');
    assert.match(shapeCanvas, /<svg x-show="\['polygon', 'line'\]/, 'las formas poligonales y lineales deben renderizarse dentro de la misma raiz');
    const shapeSvgStart = shapeCanvas.indexOf('<svg');
    const shapeSvgEnd = shapeCanvas.indexOf('</svg>', shapeSvgStart);
    const shapeSvg = shapeCanvas.slice(shapeSvgStart, shapeSvgEnd);
    assert.equal(shapeSvg.includes('<template'), false, 'el SVG del lienzo no debe contener plantillas que Alpine no procese como HTML');
    assert.match(shapeSvg, /<g x-show="shapeGeometry\(el\.shape\)\.type === 'polygon'">/, 'los polígonos insertados deben tener nodos SVG directos');
    assert.match(shapeSvg, /<line x-show="shapeGeometry\(el\.shape\)\.type === 'line'"/, 'las líneas insertadas deben tener nodos SVG directos');

    for (const preset of studio.shapePresets) {
        const geometry = studio.shapeGeometry(preset.shape);
        if (geometry.type === 'polygon') {
            assert.ok(geometry.points, `${preset.id} debe dibujar un poligono`);
            assert.equal(polygonPoints.has(geometry.points), false, `${preset.id} debe tener puntos propios`);
            polygonPoints.add(geometry.points);
            assert.ok(shapeSvg.includes("shapeGeometry(el.shape).type === 'polygon'"), `${preset.id} debe tener un poligono visible en el lienzo`);
            continue;
        }
        if (geometry.type === 'line' && preset.id !== 'decorative_line') {
            assert.match(gallery, /shapeGeometry\(preset\.shape\)\.type === 'line'/, `${preset.id} debe dibujar su linea en la miniatura`);
            assert.ok(shapeSvg.includes("shapeGeometry(el.shape).type === 'line'"), `${preset.id} debe tener una linea visible en el lienzo`);
            continue;
        }
        assert.ok(gallery.includes(`preset.id === '${preset.id}'`), `${preset.id} debe tener miniatura propia`);
    }

    studio.addShape('circle');
    const circle = studio.selectedElement;
    studio.addShape('ellipse');
    const ellipse = studio.selectedElement;
    const aspect = studio.canvasWidth / studio.canvasHeight;
    assert.equal(Number((circle.width / ellipse.width).toFixed(2)), 0.67);
    assert.ok((ellipse.width / (ellipse.height / aspect)) > 2, 'la elipse debe tener una proporción distinta del círculo');
});

test('las cuatro secciones de Elementos son acordeones iguales y Configurar muestra queda independiente', () => {
    const designer = readFileSync(designerPath, 'utf8');
    const toolsStart = designer.indexOf('SUB-TAB 1: HERRAMIENTAS DE INSERCIÓN');
    const toolsEnd = designer.indexOf('SUB-TAB 2: BIBLIOTECA INSTITUCIONAL', toolsStart);
    const tools = designer.slice(toolsStart, toolsEnd);

    for (const [key, label] of [
        ['texts', 'Textos Dinámicos'],
        ['institutional', 'Elementos Institucionales'],
        ['academic', 'Calificación y vigencia'],
        ['shapes', 'Franjas y formas'],
    ]) {
        assert.ok(tools.includes(`resourceSections.${key} = !resourceSections.${key}`), `${label} debe abrir y cerrar`);
        assert.ok(tools.includes(`:aria-expanded="resourceSections.${key}"`), `${label} debe exponer el estado`);
        assert.ok(tools.includes(`x-show="resourceSections.${key}"`), `${label} debe controlar su contenido`);
    }

    assert.match(tools, /resourceSections: \{ texts: false, institutional: false, academic: false, shapes: false \}/);
    assert.match(tools, /<h3[^>]*>Configurar muestra<\/h3>/);
    assert.match(tools, /<p[^>]*>Los datos del participante y las políticas de cada tipo se prueban desde la pestaña Datos\.<\/p>/);
    assert.match(tools, /<button[^>]*@click="leftTab = 'data'"[^>]*>Configurar muestra →<\/button>/);
    assert.equal(tools.includes('aria-label="Bloques académicos"'), false);
});

function createStudio(overrides = {}, options = {}) {
    const timers = createTimers();
    const browserEvents = eventTarget();
    const documentEvents = eventTarget();
    const opened = [];
    const observers = [];
    const fetchRequests = [];
    const indexedDB = options.indexedDB || createIndexedDb();
    const navigator = { ...eventTarget(), onLine: options.online !== false };
    const viewport = {
        clientWidth: options.width ?? 1000,
        clientHeight: options.height ?? 700,
        scrollLeft: 0, scrollTop: 0,
        getBoundingClientRect() { return { x: 0, y: 0, left: 0, top: 0, width: this.clientWidth, height: this.clientHeight }; },
    };
    const style = () => ({ setProperty(name, value) { this[name] = value; } });
    const stage = { style: style() };
    const sheet = {
        style: style(),
        getBoundingClientRect: () => ({ width: 820, height: 580, x: 0, y: 0, left: 0, top: 0 }),
    };
    const nodes = Object.fromEntries(['schemaJsonInput', 'createNewVersionInput', 'changeSummaryInput', 'expectedRevisionInput'].map(id => [id, { value: '' }]));
    const form = {
        submissions: 0,
        checkValidity: () => true,
        reportValidity: () => true,
        submit() { this.submissions++; },
        requestSubmit() { this.submissions++; },
        querySelector(selector) {
            if (selector.includes('create_new_version')) { return nodes.createNewVersionInput; }
            if (selector.includes('change_summary')) { return nodes.changeSummaryInput; }
            if (selector.includes('schema_json')) { return nodes.schemaJsonInput; }
            if (selector.includes('expected_revision')) { return nodes.expectedRevisionInput; }
            return null;
        },
    };
    nodes.studioForm = form;
    nodes.certificateCanvasSheet = sheet;
    const document = {
        ...documentEvents,
        get listenerCount() { return documentEvents.listenerCount; },
        getElementById(id) { return nodes[id] ?? null; },
        querySelector(selector) { return selector.startsWith('#') ? nodes[selector.slice(1)] : null; },
        activeElement: null,
        documentElement: { style: style() },
        body: { style: style() },
    };
    const window = {
        ...browserEvents,
        get listenerCount() { return browserEvents.listenerCount; },
        navigator,
        indexedDB,
        innerWidth: options.width ?? 1400,
        innerHeight: options.height ?? 900,
        performance: { now: () => timers.now },
        URL: {
            createObjectURL(blob) { const url = `blob:studio/${fetchRequests.length}/${blob.size || 0}`; return url; },
            revokeObjectURL(url) { window.revokedUrls.push(url); },
        },
        revokedUrls: [],
        confirm: () => false,
        open(...args) { opened.push(args); },
        fetch: options.fetch || (async (url, init) => {
            fetchRequests.push({ url, init });
            return {
                ok: true,
                status: 200,
                headers: { get: name => name === 'content-type' ? (init?.method === 'POST' ? 'application/pdf' : 'application/json') : (name === 'server-timing' ? 'preparation;dur=2.5, generation;dur=8' : null) },
                json: async () => ({ revision: 'a'.repeat(64) }),
                blob: async () => ({ type: 'application/pdf', size: 12 }),
            };
        }),
        location: { href: '', assign(value) { this.href = value; } },
        setTimeout: timers.setTimeout,
        clearTimeout: timers.clearTimeout,
        requestAnimationFrame(callback) { return timers.setTimeout(callback, 0); },
        cancelAnimationFrame: timers.clearTimeout,
    };
    class ResizeObserver {
        constructor(callback) { this.callback = callback; this.disconnected = false; observers.push(this); }
        observe(target) { this.target = target; }
        disconnect() { this.disconnected = true; }
    }
    window.ResizeObserver = ResizeObserver;
    const context = vm.createContext({
        window, document, ResizeObserver, console,
        setTimeout: timers.setTimeout,
        clearTimeout: timers.clearTimeout,
        requestAnimationFrame: window.requestAnimationFrame,
        cancelAnimationFrame: window.cancelAnimationFrame,
        getComputedStyle: () => ({ paddingLeft: '0px', paddingRight: '0px', paddingTop: '0px', paddingBottom: '0px' }),
        HTMLFormElement: { prototype: { submit() { this.submissions++; } } },
    });
    const source = readFileSync(controllerPath, 'utf8').replace(/^\s*<script[^>]*>/i, '').replace(/<\/script>\s*$/i, '');
    vm.runInContext(source, context, { filename: controllerPath.pathname });
    const studio = context.certificateStudio({
        templateId: 7, name: 'Plantilla académica', category: 'academica', description: 'Descripción inicial',
        userId: 9, saveUrl: '/plantillas/7/disenador', csrfToken: 'csrf-token', initialRevision: '0'.repeat(64),
        orientation: 'landscape', initialSchema: { primary_color: '#110b51', retained_option: 'preserve' },
        initialElements: [element()], assets: {},
        previewPdfUrl: '/plantillas/7/previsualizar-pdf', backLink: '/plantillas',
        ...overrides,
    });
    studio.$refs = { canvasViewport: viewport, canvasStage: stage, pdfFrame: { src: '' } };
    studio.$nextTick = callback => callback();
    studio.$watch = () => () => {};
    studio.init();
    timers.advance(0);

    return { studio, timers, viewport, stage, sheet, nodes, form, window, document, opened, observers, indexedDB, fetchRequests };
}

function pointer(overrides = {}) {
    const capture = [];
    const released = [];
    const target = {
        setPointerCapture(id) { capture.push(id); },
        hasPointerCapture(id) { return capture.includes(id) && !released.includes(id); },
        releasePointerCapture(id) { released.push(id); },
        closest: () => null,
    };
    return {
        pointerId: 4, pointerType: 'mouse', button: 0, isPrimary: true,
        clientX: 100, clientY: 100, target, currentTarget: target,
        preventDefault() { this.prevented = true; },
        stopPropagation() {}, capture, released,
        ...overrides,
    };
}

function assertInsideSheet(item) {
    assert.ok(item.x >= 0 && item.y >= 0, `${item.id} debe quedar dentro de la hoja`);
    assert.ok(item.width > 0 && item.height > 0, `${item.id} debe conservar dimensiones positivas`);
    assert.ok(item.x + item.width <= 100.01 && item.y + item.height <= 100.01, `${item.id} desborda la hoja`);
}

function assertNoOverlaps(items) {
    for (let i = 0; i < items.length; i++) {
        for (let j = i + 1; j < items.length; j++) {
            const a = items[i];
            const b = items[j];
            const overlaps = a.x < b.x + b.width - 0.01 && a.x + a.width > b.x + 0.01
                && a.y < b.y + b.height - 0.01 && a.y + a.height > b.y + 0.01;
            assert.equal(overlaps, false, `${a.id} se superpone con ${b.id}`);
        }
    }
}

test('undo y redo restauran elementos, esquema, orientación y metadatos del documento', () => {
    const { studio } = createStudio();
    const saved = studio.serializeDocument();
    studio.elements[0].x = 35;
    studio.schema.primary_color = '#950d1f';
    studio.orientation = 'portrait';
    studio.name = 'Plantilla revisada';
    studio.category = 'reconocimiento';
    studio.description = 'Texto corregido';
    studio.markDirty();
    studio.flushHistory();
    const edited = studio.serializeDocument();

    studio.undo();

    assert.equal(studio.serializeDocument(), saved);
    assert.equal(studio.isDirty, false);
    studio.redo();
    assert.equal(studio.serializeDocument(), edited);
    assert.equal(studio.isDirty, true);
});

test('una edición continua del inspector crea un estado sin duplicados tras 400 ms', () => {
    const { studio, timers } = createStudio();
    const initialCount = studio.undoStack.length;

    studio.elements[0].content = 'Primera escritura';
    studio.markDirty();
    timers.advance(200);
    studio.elements[0].content = 'Escritura completa';
    studio.markDirty();
    timers.advance(399);

    assert.equal(studio.undoStack.length, initialCount);
    assert.equal(studio.isDirty, true);
    timers.advance(1);
    assert.equal(studio.undoStack.length, initialCount + 1);
    studio.markDirty();
    timers.advance(400);
    studio.pushHistoryState();
    assert.equal(studio.undoStack.length, initialCount + 1);
    studio.undo();
    assert.equal(studio.elements[0].content, 'Contenido de prueba');
});

test('una edición nueva después de deshacer descarta rehacer sin perder el punto guardado', () => {
    const { studio } = createStudio();
    studio.elements[0].x = 20;
    studio.markDirty();
    studio.flushHistory();
    studio.undo();

    studio.elements[0].x = 45;
    studio.markDirty();
    studio.flushHistory();
    studio.redo();

    assert.equal(studio.elements[0].x, 45);
    assert.equal(studio.redoStack.length, 0);
    studio.undo();
    assert.equal(studio.isDirty, false);
});

test('deshacer captura primero una escritura pendiente del inspector', () => {
    const { studio } = createStudio();
    studio.name = 'Nombre todavía sin confirmar';
    studio.markDirty();

    studio.undo();

    assert.equal(studio.name, 'Plantilla académica');
    studio.redo();
    assert.equal(studio.name, 'Nombre todavía sin confirmar');
});

test('las dimensiones editadas en el inspector permanecen dentro de la hoja', () => {
    const { studio } = createStudio();
    studio.selectElement('heading');
    Object.assign(studio.selectedElement, { x: 95, y: 90, width: 50, height: 25 });

    studio.markDirty();
    studio.flushHistory();

    assert.equal(studio.selectedElement.x, 50);
    assert.equal(studio.selectedElement.y, 75);
    assertInsideSheet(studio.selectedElement);
    studio.undo();
    assert.equal(studio.selectedElement.x, 10);
    assert.equal(studio.selectedElement.width, 20);
    assert.equal(studio.isDirty, false);
});

test('los comandos de edición respetan elementos bloqueados y obligatorios', () => {
    const { studio } = createStudio({ initialElements: [element({ is_locked: true })] });
    studio.selectElement('heading');
    const original = JSON.stringify(studio.elements);

    studio.alignElementCenter('x');
    studio.bringToFront('heading');
    studio.sendToBack('heading');
    studio.changeFontSize(2);
    studio.setTextAlign('right');
    studio.insertVariable('{{certificado.codigo}}');
    studio.deleteElement('heading');

    assert.equal(JSON.stringify(studio.elements), original);
    assert.equal(studio.isDirty, false);
    studio.elements[0].is_locked = false;
    studio.elements[0].is_mandatory = true;
    studio.deleteElement('heading');
    assert.equal(studio.elements.length, 1);
});

test('el rectángulo de selección selecciona solo elementos desbloqueados dentro del lienzo', () => {
    const { studio, window } = createStudio({
        initialElements: [
            element({ id: 'first', x: 10, y: 10, width: 20, height: 10 }),
            element({ id: 'second', x: 32, y: 20, width: 12, height: 6 }),
            element({ id: 'locked', x: 12, y: 12, is_locked: true }),
            element({ id: 'outside', x: 70, y: 70 }),
        ],
    });
    const start = pointer({ clientX: 80, clientY: 45 });
    studio.startMarquee(start);
    assert.ok(studio.marqueeStart);

    studio.handlePointerMove(pointer({ clientX: 360, clientY: 180 }));

    assert.deepEqual(JSON.parse(JSON.stringify(studio.selectedIds)), ['first', 'second']);
    assert.ok(studio.selectionBox.width > 0);
    assert.ok(studio.selectionBox.height > 0);
    window.dispatch('pointerup', pointer());
    assert.equal(studio.selectionBox, null);
});

test('el marco del preset se selecciona, mueve, edita y elimina como una forma normal', () => {
    const frame = element({
        id: 'preset-institucional-clasica-frame-outer',
        type: 'shape',
        name: 'Marco exterior',
        x: 5,
        y: 5,
        width: 60,
        height: 50,
        z_index: 1,
        is_reference_margin: false,
        styles: { fill: 'transparent', border_color: '#950d1f' },
    });
    const content = element({ id: 'content', x: 10, y: 10, width: 20, height: 10, z_index: 20 });
    const { studio } = createStudio({
        initialSchema: { layout_profile: 'predefined', ornamental_frames_mode: 'elements', border_style: 'institutional' },
        initialElements: [frame, content],
    });

    assert.equal(studio.sortedLayers.at(-1).id, frame.id);
    studio.selectElement(frame.id);
    assert.equal(studio.selectedId, frame.id);
    studio.startDrag(pointer({ clientX: 100, clientY: 100 }), frame.id);
    studio.handlePointerMove(pointer({ clientX: 182, clientY: 158 }));
    studio.handlePointerUp(pointer());
    studio.selectedElement.styles.border_color = '#123456';
    studio.selectedElement.styles.border_width = 2.5;
    studio.selectedElement.styles.border_style = 'dashed';
    studio.markDirty();
    const editedFrame = studio.elements.find(item => item.id === frame.id);

    assert.equal(editedFrame.x, 15);
    assert.equal(editedFrame.y, 15);
    assert.equal(editedFrame.styles.border_color, '#123456');
    assert.equal(editedFrame.styles.border_width, 2.5);
    assert.equal(editedFrame.styles.border_style, 'dashed');
    assert.match(readFileSync(designerPath, 'utf8'), /@click="deleteElement\(selectedElement\.id\)"\s+:disabled="selectedElement\.is_mandatory"/);
    studio.deleteElement(frame.id);
    assert.equal(studio.elements.some(item => item.id === frame.id), false);
    assert.equal(studio.elements.some(item => item.id === content.id), true);
    assert.equal(studio.hasOrnamentalFrameElements, true);
    assert.match(readFileSync(designerPath, 'utf8'), /'pointer-events-none': el\.is_locked/);
    assert.match(readFileSync(designerPath, 'utf8'), /zIndex: el\.z_index \|\| 10/);
    assert.doesNotMatch(readFileSync(controllerPath, 'utf8'), /isReferenceMargin/);
    assert.doesNotMatch(readFileSync(controllerPath, 'utf8'), /editReferenceMargins|toggleReferenceMarginEditing/);
    assert.doesNotMatch(readFileSync(designerPath, 'utf8'), /Editar márgenes|editReferenceMargins|toggleReferenceMarginEditing/);
});

test('Marco ornamental actualiza las formas de preset sin cambiar su geometría y restaura estilos ocultos', () => {
    const outer = element({
        id: 'preset-institucional-clasica-frame-outer',
        type: 'shape',
        x: 5.25,
        y: 4.5,
        width: 89.5,
        height: 91,
        z_index: 1,
        styles: { fill: 'transparent', ornamental_frame_role: 'outer' },
    });
    const originalGeometry = { x: outer.x, y: outer.y, width: outer.width, height: outer.height };
    const { studio } = createStudio({
        initialSchema: {
            layout_profile: 'predefined',
            primary_color: '#112233',
            secondary_color: '#aabbcc',
            border_style: 'institutional',
        },
        initialElements: [outer],
    });

    studio.setOrnamentalFrameStyle('ornamental-double');

    const updatedOuter = studio.elements.find(item => item.id === outer.id);
    const inner = studio.elements.find(item => item.styles?.ornamental_frame_role === 'inner');
    assert.deepEqual({ x: updatedOuter.x, y: updatedOuter.y, width: updatedOuter.width, height: updatedOuter.height }, originalGeometry);
    assert.equal(updatedOuter.styles.border_style, 'double');
    assert.equal(updatedOuter.styles.border_color, '#aabbcc');
    assert.equal(updatedOuter.is_visible, true);
    assert.equal(inner.styles.border_style, 'solid');
    assert.equal(inner.is_visible, true);
    assert.equal(studio.schema.border_style, 'ornamental-double');
    assert.equal(studio.schema.page.border_style, 'ornamental-double');
    assert.equal(studio.hasOrnamentalFrameElements, true);

    studio.setOrnamentalFrameStyle('none');
    assert.equal(studio.elements.some(item => item.styles?.ornamental_frame_role && item.is_visible), false);
    studio.setOrnamentalFrameStyle('modern-line');
    assert.equal(updatedOuter.is_visible, true);
    assert.equal(inner.is_visible, false);

    studio.setOrnamentalFrameStyle('decorative-corners');
    const corners = studio.elements.filter(item => item.styles?.ornamental_frame_role === 'corner');
    assert.equal(corners.length, 8);
    assert.ok(corners.every(item => item.type === 'shape' && item.is_visible && !item.is_locked));
    assert.ok(corners.every(item => item.styles.border_width === 0));
});

test('Marco ornamental conserva el comportamiento anterior en plantillas personalizadas', () => {
    const content = element({ id: 'custom-content', x: 17, y: 23, width: 31, height: 12 });
    const { studio } = createStudio({
        initialSchema: { layout_profile: 'custom', border_style: 'none' },
        initialElements: [content],
    });

    studio.setOrnamentalFrameStyle('institutional');

    assert.equal(studio.schema.border_style, 'institutional');
    assert.equal(studio.schema.ornamental_frames_mode, undefined);
    assert.equal(studio.elements.find(item => item.id === content.id).x, 17);
    assert.equal(studio.elements.find(item => item.id === content.id).y, 23);
    assert.equal(studio.elements.filter(item => item.styles?.ornamental_frame_role).length, 0);
    assert.equal(studio.schema.page, undefined);
});

test('Marco ornamental no modifica ni duplica los marcos bloqueados', () => {
    const lockedFrame = element({
        id: 'preset-institucional-clasica-frame-outer',
        type: 'shape',
        is_locked: true,
        styles: { fill: 'transparent', border_color: '#778899', border_width: 2, border_style: 'dashed' },
    });
    const { studio } = createStudio({
        initialSchema: { layout_profile: 'predefined', border_style: 'minimalist' },
        initialElements: [lockedFrame],
    });

    studio.setOrnamentalFrameStyle('ornamental-double');

    assert.equal(studio.elements.length, 1);
    assert.equal(lockedFrame.styles.border_color, '#778899');
    assert.equal(lockedFrame.styles.border_width, 2);
    assert.equal(lockedFrame.styles.border_style, 'dashed');
    assert.equal(lockedFrame.is_locked, true);
});

test('los márgenes heredados participan en selección y los elementos normales conservan su movimiento', () => {
    const margin = element({
        id: 'custom-reference-margin',
        type: 'shape',
        name: 'Margen de referencia',
        x: 0,
        y: 0,
        width: 100,
        height: 100,
        styles: { fill: '#ffffff' },
    });
    const first = element({ id: 'first', x: 10, y: 10 });
    const second = element({ id: 'second', x: 40, y: 30 });
    const { studio } = createStudio({ initialElements: [margin, first, second] });

    studio.startMarquee(pointer({ clientX: 0, clientY: 0 }));
    studio.handlePointerMove(pointer({ clientX: 820, clientY: 580 }));

    assert.deepEqual(JSON.parse(JSON.stringify(studio.selectedIds)), [margin.id, 'first', 'second']);
    studio.handlePointerUp(pointer({ clientX: 820, clientY: 580 }));
    studio.selectElement('first');
    studio.startDrag(pointer({ clientX: 100, clientY: 100 }), 'first');
    studio.handlePointerMove(pointer({ clientX: 150, clientY: 140 }));
    studio.handlePointerUp(pointer({ clientX: 150, clientY: 140 }));
    const unchangedMargin = studio.elements.find(item => item.id === margin.id);

    assert.equal(studio.elements.find(item => item.id === first.id).x, 16.1);
    assert.equal(studio.elements.find(item => item.id === first.id).y, 16.9);
    assert.equal(studio.elements.find(item => item.id === second.id).x, 40);
    assert.equal(studio.elements.find(item => item.id === second.id).y, 30);
    assert.equal(unchangedMargin.x, 0);
    assert.equal(unchangedMargin.y, 0);
});

test('marcos normales participan en selección múltiple, movimiento, duplicación y eliminación conjunta', () => {
    const frame = element({
        id: 'preset-mixto-frame-outer',
        type: 'shape',
        name: 'Marco exterior',
        x: 5,
        y: 5,
        width: 70,
        height: 60,
        z_index: 1,
        is_reference_margin: false,
    });
    const first = element({ id: 'first', x: 10, y: 10 });
    const second = element({ id: 'second', x: 40, y: 30 });
    const customMargin = element({ id: 'custom-reference-margin', type: 'shape', name: 'Margen de referencia', is_reference_margin: true, x: 6, y: 6, width: 68, height: 58 });
    const locked = element({ id: 'locked', x: 12, y: 12, is_locked: true });
    const { studio } = createStudio({ initialElements: [frame, first, second, customMargin, locked] });

    studio.startMarquee(pointer({ clientX: 0, clientY: 0 }));
    studio.handlePointerMove(pointer({ clientX: 820, clientY: 580 }));
    assert.deepEqual(JSON.parse(JSON.stringify(studio.selectedIds)), [frame.id, 'first', 'second', customMargin.id]);
    studio.handlePointerUp(pointer({ clientX: 820, clientY: 580 }));

    studio.startDrag(pointer({ clientX: 100, clientY: 100 }), 'first');
    studio.handlePointerMove(pointer({ clientX: 150, clientY: 140 }));
    studio.handlePointerUp(pointer({ clientX: 150, clientY: 140 }));

    assert.equal(studio.elements.find(item => item.id === frame.id).x, 11.1);
    assert.equal(studio.elements.find(item => item.id === frame.id).y, 11.9);
    assert.equal(studio.elements.find(item => item.id === 'first').x, 16.1);
    assert.equal(studio.elements.find(item => item.id === 'first').y, 16.9);
    assert.equal(studio.elements.find(item => item.id === 'second').x, 46.1);
    assert.equal(studio.elements.find(item => item.id === 'second').y, 36.9);
    assert.equal(studio.elements.find(item => item.id === customMargin.id).x, 12.1);
    assert.equal(studio.elements.find(item => item.id === customMargin.id).y, 12.9);
    assert.equal(studio.elements.find(item => item.id === locked.id).x, 12);

    assert.equal(studio.duplicateSelection(), true);
    assert.equal(studio.selectedElements.length, 4);
    assert.equal(studio.selectedElements[0].is_reference_margin, false);
    assert.equal(studio.deleteSelection(), true);
    assert.equal(studio.elements.filter(item => item.id !== locked.id).length, 4);
    assert.equal(studio.elements.find(item => item.id === customMargin.id).x, 12.1);
    assert.equal(studio.elements.find(item => item.id === locked.id).x, 12);
});

test('arrastrar una selección múltiple conserva distancias y no mueve elementos bloqueados', () => {
    const locked = element({ id: 'locked', x: 15, y: 15, is_locked: true });
    const { studio } = createStudio({
        initialElements: [
            element({ id: 'first', x: 10, y: 10 }),
            element({ id: 'second', x: 40, y: 30 }),
            locked,
        ],
    });
    studio.selectElement('first');
    studio.selectElement('second', { ctrlKey: true });
    const start = pointer({ clientX: 100, clientY: 100 });
    studio.startDrag(start, 'first');

    studio.handlePointerMove(pointer({ clientX: 150, clientY: 140 }));
    studio.handlePointerUp(start);

    assert.equal(studio.elements[0].x, 16.1);
    assert.equal(studio.elements[0].y, 16.9);
    assert.equal(studio.elements[1].x, 46.1);
    assert.equal(studio.elements[1].y, 36.9);
    assert.equal(studio.elements[2].x, locked.x);
    assert.equal(studio.elements[2].y, locked.y);
});

test('duplicar una selección crea copias con el mismo desplazamiento relativo y excluye bloqueados', () => {
    const { studio } = createStudio({
        initialElements: [
            element({ id: 'first', x: 10, y: 10 }),
            element({ id: 'second', x: 40, y: 30 }),
            element({ id: 'locked', x: 20, y: 20, is_locked: true }),
        ],
    });
    studio.selectElement('first');
    studio.selectElement('second', { ctrlKey: true });

    studio.duplicateSelection();

    assert.equal(studio.elements.length, 5);
    const copies = studio.selectedElements;
    assert.equal(copies.length, 2);
    assert.equal(copies[1].x - copies[0].x, 30);
    assert.equal(copies[1].y - copies[0].y, 20);
    assert.equal(copies[0].is_locked, false);
    assert.equal(studio.elements[2].id, 'locked');
});

test('eliminar una selección múltiple conserva bloqueados y elementos obligatorios', () => {
    const { studio } = createStudio({
        initialElements: [
            element({ id: 'first' }),
            element({ id: 'locked', is_locked: true }),
            element({ id: 'mandatory', is_mandatory: true }),
        ],
    });
    studio.selectElement('first');
    studio.selectElement('mandatory', { ctrlKey: true });
    studio.selectElement('locked', { ctrlKey: true });

    studio.deleteSelection();

    assert.deepEqual(JSON.parse(JSON.stringify(studio.elements.map(item => item.id))), ['locked', 'mandatory']);
    assert.deepEqual(JSON.parse(JSON.stringify([...studio.selectedIds].sort())), ['locked', 'mandatory']);
});

test('el arrastre usa captura de puntero, ignora otros punteros y respeta todos los bordes', () => {
    const { studio } = createStudio();
    const event = pointer();
    const initialCount = studio.undoStack.length;
    studio.startDrag(event, 'heading');

    studio.handlePointerMove(pointer({ pointerId: 99, clientX: 5000, clientY: 5000 }));
    assert.equal(studio.elements[0].x, 10);
    studio.handlePointerMove(pointer({ clientX: 5000, clientY: 5000 }));
    studio.handlePointerUp(event);

    assert.deepEqual(event.capture, [4]);
    assert.ok(event.released.includes(4));
    assert.equal(studio.elements[0].x, 80);
    assert.equal(studio.elements[0].y, 90);
    assert.equal(studio.isDragging, false);
    assert.equal(studio.undoStack.length, initialCount + 1);
    studio.undo();
    assert.equal(studio.elements[0].x, 10);
});

test('redimensionar limita el tamaño al espacio restante y se puede deshacer', () => {
    const { studio } = createStudio({ initialElements: [element({ x: 70, y: 80 })] });
    const event = pointer();
    studio.startResize(event, 'heading');

    studio.handlePointerMove(pointer({ clientX: 5000, clientY: 5000 }));
    studio.handlePointerUp(event);

    assert.equal(studio.elements[0].width, 30);
    assert.equal(studio.elements[0].height, 20);
    assertInsideSheet(studio.elements[0]);
    studio.undo();
    assert.equal(studio.elements[0].width, 20);
    assert.equal(studio.elements[0].height, 10);
});

test('cancelar un gesto restaura su geometría y conserva los cambios disponibles para rehacer', () => {
    const { studio } = createStudio();
    studio.elements[0].x = 20;
    studio.markDirty();
    studio.flushHistory();
    studio.undo();
    const historyLength = studio.undoStack.length;
    const event = pointer();
    studio.startDrag(event, 'heading');
    studio.handlePointerMove(pointer({ clientX: 5000, clientY: 5000 }));

    studio.handlePointerCancel(pointer({ pointerId: 99 }));
    assert.equal(studio.isDragging, true);
    studio.handlePointerCancel(event);

    assert.equal(studio.elements[0].x, 10);
    assert.equal(studio.elements[0].y, 10);
    assert.equal(studio.undoStack.length, historyLength);
    assert.equal(studio.isDirty, false);
    assert.equal(studio.isDragging, false);
    assert.ok(event.released.includes(4));
    studio.redo();
    assert.equal(studio.elements[0].x, 20);
});

test('ni arrastre ni redimensionado comienzan sobre un elemento bloqueado', () => {
    const { studio } = createStudio({ initialElements: [element({ is_locked: true })] });
    const event = pointer();

    studio.startDrag(event, 'heading');
    studio.startResize(event, 'heading');
    studio.handlePointerMove(pointer({ clientX: 5000, clientY: 5000 }));
    studio.handlePointerUp(event);

    assert.deepEqual(event.capture, []);
    assert.equal(studio.elements[0].x, 10);
    assert.equal(studio.elements[0].width, 20);
});

test('seleccionar en móvil conserva visible el lienzo', () => {
    const { studio } = createStudio({}, { width: 390 });
    studio.activePanel = 'canvas';

    studio.selectElement('heading');

    assert.equal(studio.selectedId, 'heading');
    assert.equal(studio.activePanel, 'canvas');
});

test('el cambio de ancho actualiza el modo móvil sin marcar el documento como modificado', () => {
    const { studio, window } = createStudio();
    assert.equal(studio.isDesktop, true);
    window.innerWidth = 390;

    window.dispatch('resize', {});

    assert.equal(studio.isDesktop, false);
    studio.activePanel = 'inspector';
    window.innerWidth = 1280;
    window.dispatch('resize', {});
    assert.equal(studio.isDesktop, true);
    assert.equal(studio.activePanel, 'canvas');
    assert.equal(studio.isDirty, false);
});

test('el estado inicial conserva la versión actual y el alias de regreso del catálogo', () => {
    const { studio } = createStudio({ currentVersion: 5, backUrl: '/catalogo-plantillas' });

    assert.equal(studio.currentVersion, 5);
    assert.equal(studio.backUrl, '/catalogo-plantillas');
    assert.equal(studio.backLink, '/catalogo-plantillas');
});

test('el zoom respeta 20–200 y ajustar calcula una escala que cabe en el viewport', () => {
    const { studio, viewport } = createStudio({}, { width: 300, height: 400 });

    studio.setZoom(5);
    assert.equal(studio.zoom, 20);
    studio.setZoom(999);
    assert.equal(studio.zoom, 200);
    studio.fitCanvas();

    assert.ok(studio.zoom >= 20 && studio.zoom <= 200);
    assert.ok(820 * studio.zoom / 100 <= viewport.clientWidth);
    assert.ok(580 * studio.zoom / 100 <= viewport.clientHeight);
    studio.orientation = 'portrait';
    studio.fitCanvas();
    assert.ok(580 * studio.zoom / 100 <= viewport.clientWidth);
    assert.ok(820 * studio.zoom / 100 <= viewport.clientHeight);
});

test('la resolución de recursos conserva imágenes al cambiar el filtro de biblioteca', () => {
    const { studio } = createStudio({ assets: { logos: [{ id: 17, category: 'logo', url: '/storage/escudo.svg' }], signatures: [] } });
    studio.libFilter = 'signature';

    const url = studio.resolveAssetUrl({ asset_id: '17' });

    assert.equal(url, '/storage/escudo.svg');
});

test('la muestra resuelve puntaje, mención y vencimiento sin alterar el documento', () => {
    const { studio } = createStudio();
    studio.sampleData.score = '85';
    studio.sampleData.scoreLabel = 'Excelente';
    studio.sampleData.validityType = 'years';
    studio.sampleData.expirationDate = '20 de septiembre de 2029';

    const text = studio.interpolateText('{{certificado.puntaje}} | {{certificado.calificacion}} | {{certificado.mencion}} | {{certificado.vigencia_corta}}');

    assert.equal(text, '85 | Excelente | Excelente | Hasta 20 de septiembre de 2029');
    assert.equal(studio.isDirty, false);
});

test('la muestra permanente no inventa vencimiento ni nota y conserva variables desconocidas', () => {
    const { studio } = createStudio();
    studio.sampleProfile = 'speaker';
    studio.updateSampleProfile();

    const text = studio.interpolateText('{{certificado.fecha_vencimiento}}|{{certificado.puntaje}}|{{certificado.vigencia_corta}}|{{campos.personalizado}}');

    assert.equal(text, '||PERMANENTE|{{campos.personalizado}}');
    assert.equal(studio.isDirty, false);
});

test('la muestra conserva una calificación numérica igual a cero', () => {
    const { studio } = createStudio();
    studio.sampleData.score = 0;
    studio.sampleData.scoreLabel = '';

    const text = studio.interpolateText('{{certificado.puntaje}}|{{certificado.calificacion}}');

    assert.equal(text, '0|0 pts');
});

test('la opacidad inicial coincide con el inspector y seleccionar no crea cambios pendientes', () => {
    const { studio, timers } = createStudio({
        initialElements: [element(), element({ id: 'transparent', opacity: 0 }), element({ id: 'null-opacity', opacity: null })],
    });
    assert.equal(studio.elements[0].opacity, 1);
    assert.equal(studio.elements[1].opacity, 0);
    assert.equal(studio.elements[2].opacity, 1);
    assert.equal(studio.createElement('text').opacity, 1);

    studio.selectElement('heading');
    studio.markDirty();
    timers.advance(400);

    assert.equal(studio.selectedElement.opacity, 1);
    assert.equal(studio.isDirty, false);
    assert.equal(studio.undoStack.length, 1);
});

test('el inspector recibe los estilos tipográficos heredados sin sobrescribir los estilos canónicos', () => {
    const { studio } = createStudio({
        initialElements: [element({
            font_family: 'Times-Roman', line_height: 1.8, letter_spacing: 0.7, text_transform: 'uppercase',
            styles: { line_height: 1.3 },
        })],
    });

    assert.equal(studio.elements[0].styles.font_family, 'Times-Roman');
    assert.equal(studio.elements[0].styles.line_height, 1.3);
    assert.equal(studio.elements[0].styles.letter_spacing, 0.7);
    assert.equal(studio.elements[0].styles.text_transform, 'uppercase');
    assert.equal(studio.isDirty, false);
});

test('la tipografía general actualiza textos y firmas sin cambiar tamaños ni geometría', () => {
    const text = element({
        id: 'text',
        type: 'text',
        x: 12,
        y: 18,
        width: 35,
        height: 8,
        styles: { font_family: 'Helvetica', font_size: 20 },
    });
    const signature = element({
        id: 'signature',
        type: 'signature_block',
        x: 15,
        y: 70,
        width: 30,
        height: 18,
        styles: { signature_name_size: 12, signature_title_size: 8 },
    });
    const customFont = element({
        id: 'custom-font',
        type: 'text',
        styles: { font_family: 'Courier', font_size: 14 },
    });
    const oldPresetText = element({
        id: 'old-preset-text',
        type: 'text',
        styles: { font_family: 'DejaVu Serif', font_size: 16 },
    });
    const image = element({ id: 'image', type: 'image', styles: { object_fit: 'contain' } });
    const { studio } = createStudio({
        initialSchema: { font_family: 'Helvetica' },
        initialElements: [text, signature, customFont, image],
    });
    const originalGeometry = studio.elements.map(({ x, y, width, height, styles }) => ({
        x, y, width, height, fontSize: styles.font_size, signatureNameSize: styles.signature_name_size,
    }));

    studio.setDocumentFontFamily('Times-Roman');

    assert.equal(studio.schema.font_family, 'Times-Roman');
    assert.equal(studio.elements[0].styles.font_family, 'Times-Roman');
    assert.equal(studio.elements[1].styles.font_family, 'Times-Roman');
    assert.equal(studio.elements[2].styles.font_family, 'Courier');
    assert.equal(Object.hasOwn(studio.elements[3].styles, 'font_family'), false);
    assert.deepEqual(studio.elements.map(({ x, y, width, height, styles }) => ({
        x, y, width, height, fontSize: styles.font_size, signatureNameSize: styles.signature_name_size,
    })), originalGeometry);
    assert.match(readFileSync(designerPath, 'utf8'), /:value="schema\.font_family" @change="setDocumentFontFamily\(\$event\.target\.value\)"/);

    const { studio: presetStudio } = createStudio({
        initialSchema: { font_family: 'DejaVu Sans', layout_profile: 'predefined' },
        initialElements: [
            oldPresetText,
            element({ id: 'preset-custom-font', type: 'text', styles: { font_family: 'Courier', font_size: 14 } }),
        ],
    });
    presetStudio.setDocumentFontFamily('Times-Roman');
    assert.equal(presetStudio.elements[0].styles.font_family, 'Times-Roman');
    assert.equal(presetStudio.elements[1].styles.font_family, 'Courier');
});

test('guardar serializa el esquema completo una sola vez sin crear una versión nueva', async () => {
    const { studio, fetchRequests } = createStudio();
    await studio.draftReady;
    studio.elements[0].content = 'Texto definitivo';
    studio.markDirty();
    studio.versionChangeSummary = 'No debe enviarse en un guardado normal';

    await studio.autoSave();

    assert.equal(fetchRequests.length, 1);
    assert.equal(studio.isSaving, false);
    const schema = JSON.parse(JSON.parse(fetchRequests[0].init.body).schema_json);
    assert.equal(schema.retained_option, 'preserve');
    assert.equal(schema.elements[0].content, 'Texto definitivo');
});

test('guardar conserva estilos canónicos y actualiza la hoja sin modificar el modelo del editor', async () => {
    const { studio, fetchRequests } = createStudio({
        orientation: 'portrait',
        initialSchema: {
            page: { orientation: 'landscape', width_mm: 297, height_mm: 210, bleed_mm: 3, print_note: 'Conservar' },
        },
        initialElements: [
            element({
                font_size: 44, font_weight: 'normal', font_style: 'italic', text_align: 'left',
                text_color: '#aabbcc', font_family: 'Times-Roman', line_height: 2, letter_spacing: 3, text_transform: 'uppercase',
                styles: {
                    font_size: 11.5, font_weight: 'bold', font_style: 'normal', text_align: 'center',
                    text_color: '#110b51', font_family: 'Helvetica', line_height: 1.4, letter_spacing: 1.2, text_transform: 'none',
                },
            }),
            element({ id: 'photo', type: 'image', object_fit: 'contain', styles: { object_fit: 'cover' } }),
        ],
    });
    await studio.draftReady;
    studio.elements[0].content = 'Estilos preservados';
    const before = studio.serializeDocument();
    studio.markDirty();

    await studio.autoSave();

    const schema = JSON.parse(JSON.parse(fetchRequests[0].init.body).schema_json);
    const text = schema.elements[0];
    assert.equal(text.styles.font_size, 11.5);
    assert.equal(text.styles.line_height, 1.4);
    assert.equal(text.styles.letter_spacing, 1.2);
    assert.equal(text.styles.text_transform, 'none');
    for (const alias of ['font_size', 'font_weight', 'font_style', 'text_align', 'text_color', 'font_family', 'line_height', 'letter_spacing', 'text_transform']) {
        assert.equal(Object.hasOwn(text, alias), false, `el alias ${alias} no debe sobrescribir styles`);
    }
    assert.equal(schema.elements[1].styles.object_fit, 'cover');
    assert.equal(Object.hasOwn(schema.elements[1], 'object_fit'), false);
    assert.deepEqual(schema.page, { paper_format: 'a4', orientation: 'portrait', width_mm: 210, height_mm: 297, bleed_mm: 3, print_note: 'Conservar' });
    assert.equal(studio.serializeDocument(), before);
    assert.equal(studio.elements[0].font_size, 44);
    assert.equal(studio.elements[1].object_fit, 'contain');
});

test('guardar conserva los aliases heredados cuando no existe su equivalente en styles', async () => {
    const { studio, fetchRequests } = createStudio({
        initialElements: [
            element({ font_family: 'Times-Roman', font_size: 18 }),
            element({ id: 'photo', type: 'image', object_fit: 'contain' }),
        ],
    });
    await studio.draftReady;
    delete studio.elements[0].styles.font_size;
    delete studio.elements[0].styles.font_family;
    studio.markDirty();

    await studio.autoSave();

    const schema = JSON.parse(JSON.parse(fetchRequests[0].init.body).schema_json);
    assert.equal(schema.elements[0].font_family, 'Times-Roman');
    assert.equal(schema.elements[0].font_size, 18);
    assert.equal(Object.hasOwn(schema.elements[0].styles, 'font_size'), false);
    assert.equal(schema.elements[1].object_fit, 'contain');
    assert.equal(Object.hasOwn(schema.elements[1].styles, 'object_fit'), false);
});

test('confirmar una nueva versión envía el resumen por el formulario existente', async () => {
    const { studio, form, nodes } = createStudio();
    await studio.draftReady;
    studio.showVersionDialog = true;
    studio.versionChangeSummary = 'Distribución de firmas revisada';

    studio.createNewVersion();
    await studio.saveSubmission;

    assert.equal(form.submissions, 1);
    assert.equal(nodes.createNewVersionInput.value, '1');
    assert.equal(nodes.changeSummaryInput.value, 'Distribución de firmas revisada');
});

test('el modal de versión mantiene Tab y Shift Tab entre controles visibles y habilitados', () => {
    const { studio, document } = createStudio();
    const control = attributes => ({
        disabled: false, tabIndex: 0, getClientRects: () => [{}],
        focus() { document.activeElement = this; }, ...attributes,
    });
    const first = control({});
    const last = control({});
    const controls = [first, control({ disabled: true }), control({ getClientRects: () => [] }), last];
    const dialog = {
        querySelectorAll: () => controls,
        contains: value => controls.includes(value),
        focus() { document.activeElement = this; },
    };
    studio.$refs.versionDialog = dialog;
    studio.showVersionDialog = true;
    const tab = shiftKey => ({ key: 'Tab', shiftKey, preventDefault() { this.prevented = true; } });
    document.activeElement = last;
    const forward = tab(false);

    studio.trapVersionFocus(forward);

    assert.equal(forward.prevented, true);
    assert.equal(document.activeElement, first);
    const backward = tab(true);
    studio.trapVersionFocus(backward);
    assert.equal(backward.prevented, true);
    assert.equal(document.activeElement, last);
    document.activeElement = null;
    studio.trapVersionFocus(tab(false));
    assert.equal(document.activeElement, first);
});

test('un modal sin controles disponibles mantiene el foco en el propio diálogo', () => {
    const { studio, document } = createStudio();
    const dialog = { querySelectorAll: () => [], focus() { document.activeElement = this; } };
    studio.$refs.versionDialog = dialog;
    studio.showVersionDialog = true;
    const event = { key: 'Tab', preventDefault() { this.prevented = true; } };

    studio.trapVersionFocus(event);

    assert.equal(event.prevented, true);
    assert.equal(document.activeElement, dialog);
});

test('un formulario inválido no se envía ni deja el guardado bloqueado', async () => {
    const { studio, form } = createStudio();
    await studio.draftReady;
    studio.name = '';
    studio.markDirty();

    const result = studio.createNewVersion();

    assert.equal(result, false);
    assert.equal(form.submissions, 0);
    assert.equal(studio.isSaving, false);
    assert.equal(studio.isDirty, true);
    assert.ok(studio.previewNotice);
});

test('el PDF usa el diseño actual sin guardar y evita solicitudes duplicadas', async () => {
    const { studio, timers, fetchRequests, window } = createStudio();
    await studio.draftReady;
    studio.elements[0].content = 'Texto no guardado';
    studio.markDirty();

    const preview = studio.previewPdf();
    assert.equal(await studio.previewPdf(), false);
    assert.equal(await preview, true);

    assert.equal(fetchRequests.length, 1);
    assert.equal(fetchRequests[0].url, '/plantillas/7/previsualizar-pdf');
    assert.equal(fetchRequests[0].init.method, 'POST');
    assert.equal(JSON.parse(fetchRequests[0].init.body).schema_json.includes('Texto no guardado'), true);
    assert.equal(studio.isDirty, true);
    assert.ok(studio.previewPdfObjectUrl.startsWith('blob:'));
    assert.equal(studio.pdfPreviewMetrics.preparation, 2.5);
    assert.equal(studio.pdfPreviewMetrics.generation, 8);
    const assignedAt = studio.pdfPreviewAssignedAt;
    timers.advance(12);
    studio.markPdfDisplayed();
    assert.equal(studio.pdfPreviewMetrics.display, Math.max(0, timers.now - assignedAt));
    studio.closePdfPreview();
    assert.equal(window.revokedUrls.length, 1);
});

test('un error al generar el PDF queda visible y libera el estado de procesamiento', async () => {
    const fetch = async () => ({
        ok: false,
        status: 500,
        headers: { get: () => 'application/json' },
        json: async () => ({ message: 'No se pudo generar el PDF.' }),
    });
    const { studio } = createStudio({}, { fetch });
    await studio.draftReady;

    assert.equal(await studio.previewPdf(), false);

    assert.equal(studio.isGeneratingPdf, false);
    assert.equal(studio.showPdfPreview, true);
    assert.equal(studio.previewNotice, 'No se pudo generar el PDF.');
    assert.equal(studio.previewPdfObjectUrl, '');
});

test('el autoguardado espera la pausa y confirma la revisión sin crear una versión nueva', async () => {
    const { studio, timers, indexedDB, fetchRequests } = createStudio();
    await studio.draftReady;
    studio.elements[0].content = 'Cambio automático';
    studio.markDirty();

    timers.advance(1499);
    await flushMicrotasks();
    assert.equal(indexedDB.records.size, 0);
    assert.equal(fetchRequests.length, 0);
    timers.advance(1);
    await flushMicrotasks();
    assert.equal(fetchRequests.length, 1);
    assert.equal(fetchRequests[0].init.method, 'PUT');
    const payload = JSON.parse(fetchRequests[0].init.body);
    assert.equal(payload.autosave, true);
    assert.equal(payload.create_new_version, false);
    assert.equal(payload.expected_revision, '0'.repeat(64));
    assert.equal(studio.baseRevision, 'a'.repeat(64));
    assert.equal(studio.saveStatus, 'saved');
    assert.equal(indexedDB.records.size, 0);
});

test('sin conexión guarda localmente y sincroniza al recuperar la red', async () => {
    const { studio, timers, indexedDB, fetchRequests, window } = createStudio({}, { online: false });
    await studio.draftReady;
    studio.elements[0].content = 'Borrador sin conexión';
    studio.markDirty();
    await flushMicrotasks();

    assert.equal(studio.saveStatus, 'offline');
    assert.equal(indexedDB.records.size, 1);
    assert.equal(fetchRequests.length, 0);

    window.navigator.onLine = true;
    window.dispatch('online', {});
    timers.advance(0);
    await flushMicrotasks();

    assert.equal(fetchRequests.length, 1);
    assert.equal(studio.saveStatus, 'saved');
    assert.equal(indexedDB.records.size, 0);
});

test('restaura el borrador local para el mismo usuario y plantilla', async () => {
    const first = createStudio({}, { online: false });
    await first.studio.draftReady;
    first.studio.elements[0].content = 'Cambio recuperable';
    first.studio.markDirty();
    await flushMicrotasks();

    const second = createStudio({}, { indexedDB: first.indexedDB, online: false });
    await second.studio.draftReady;

    assert.equal(second.studio.elements[0].content, 'Cambio recuperable');
    assert.equal(second.studio.isDirty, true);
    assert.equal(second.studio.saveStatus, 'offline-pending');
    assert.equal(second.indexedDB.records.size, 1);
});

test('un conflicto mantiene el borrador local y detiene la sincronización automática', async () => {
    const requests = [];
    const fetch = async (url, init) => {
        requests.push({ url, init });
        return {
            ok: false,
            status: 409,
            headers: { get: () => 'application/json' },
            json: async () => ({ message: 'La plantilla cambió.' }),
        };
    };
    const { studio, timers, indexedDB } = createStudio({}, { fetch });
    await studio.draftReady;
    studio.elements[0].content = 'Cambio en conflicto';
    studio.markDirty();
    timers.advance(1500);
    await flushMicrotasks();

    assert.equal(studio.isConflict, true);
    assert.equal(studio.saveStatus, 'conflict');
    assert.match(studio.previewNotice, /cambió/);
    assert.equal(indexedDB.records.size, 1);
    assert.equal(requests.length, 1);
});

test('Ctrl o Cmd S adelanta el autoguardado sin enviar un formulario manual', async () => {
    for (const modifier of ['ctrlKey', 'metaKey']) {
        const { studio, timers, form, fetchRequests } = createStudio();
        await studio.draftReady;
        studio.elements[0].content = 'Guardado solicitado desde el atajo';
        studio.markDirty();
        const event = {
            key: 's', [modifier]: true, target: { tagName: 'INPUT', isContentEditable: false },
            preventDefault() { this.prevented = true; },
        };

        studio.handleKeyDown(event);
        timers.advance(0);
        await flushMicrotasks();

        assert.equal(event.prevented, true);
        assert.equal(form.submissions, 0);
        assert.equal(fetchRequests.length, 1);
        assert.equal(fetchRequests[0].init.method, 'PUT');
        assert.equal(JSON.parse(fetchRequests[0].init.body).autosave, true);
    }
});

test('los atajos de flechas y deshacer/rehacer mantienen el historial del elemento', () => {
    const { studio } = createStudio();
    studio.selectElement('heading');
    const key = (value, modifiers = {}) => ({
        key: value, target: { tagName: 'DIV', isContentEditable: false },
        preventDefault() {}, ...modifiers,
    });
    studio.handleKeyDown(key('ArrowRight', { shiftKey: true }));
    studio.flushHistory();

    studio.handleKeyDown(key('z', { metaKey: true }));

    assert.equal(studio.elements[0].x, 10);
    studio.handleKeyDown(key('z', { metaKey: true, shiftKey: true }));
    assert.equal(studio.elements[0].x, 12);
});

for (const [paperFormat, paper] of Object.entries(paperFormats)) {
  for (const orientation of ['landscape', 'portrait']) {
    for (const count of [1, 2, 3, 4, 5, 6, 8]) {
        test(`adaptar ${paperFormat} ${orientation} distribuye ${count} firmas y logos sin superponer ni desbordar`, () => {
            const items = [];
            for (let i = 0; i < count; i++) {
                items.push(element({ id: `sig-${i}`, type: 'signature' }));
                items.push(element({ id: `logo-${i}`, type: 'logo' }));
            }
            const { studio } = createStudio({ paperFormat, paperFormats, orientation, initialSchema: { layout_profile: 'blank', page: { paper_format: paperFormat, orientation, width_mm: paper.width_mm, height_mm: paper.height_mm } }, initialElements: [] });
            items.forEach(item => studio.insertElement(item));

            studio.autoAdaptLayout(orientation);

            assert.equal(studio.orientation, orientation);
            for (const item of studio.elements) { assertInsideSheet(item); }
            const signatures = studio.elements.filter(item => item.type === 'signature');
            const columns = count <= 3 ? count : 2;
            const rows = [...Map.groupBy(signatures, item => item.y + item.height / 2).entries()].sort((first, second) => first[0] - second[0]);
            assert.equal(rows.length, Math.ceil(count / columns), `${paperFormat} ${orientation}, ${count} firmas: ${JSON.stringify(signatures.map(({ x, y, width, height }) => ({ x, y, width, height })))}`);
            for (const [rowIndex, [, row]] of rows.entries()) {
                assert.equal(row.length, Math.min(columns, count - rowIndex * columns));
                const rowLeft = Math.min(...row.map(item => item.x));
                const rowRight = Math.max(...row.map(item => item.x + item.width));
                assert.ok(Math.abs((rowLeft + rowRight) / 2 - 50) < 0.02, `${count} firmas en fila ${rowIndex}: ${rowLeft}, ${rowRight}`);
            }
            assertNoOverlaps(signatures);
            assertNoOverlaps(studio.elements.filter(item => item.type === 'logo'));
        });
    }
}
}

test('el bloque de firmas usa una, dos o tres columnas segun la cantidad y centra la ultima fila', () => {
    for (const count of [1, 2, 3, 4, 5, 6]) {
        const signatures = Array.from({ length: count }, (_, index) => element({
            id: `signature-${index}`,
            type: 'signature_block',
            manual_signature: true,
            content: `Autoridad ${index + 1}`,
            subtitle: `Cargo ${index + 1}`,
            x: 8,
            y: 30,
            width: 20,
            height: 8,
            styles: { signature_name_size: 12, signature_title_size: 9, signature_line_color: '#123456' },
        }));
        const { studio } = createStudio({ initialElements: signatures });
        const originalProperties = studio.signatureElements.map(({ id, content, subtitle, manual_signature, styles }) => ({ id, content, subtitle, manual_signature, styles: JSON.parse(JSON.stringify(styles)) }));

        studio.fitSignatureBlock({ commit: false, recalculateDimensions: true });

        const columns = count <= 3 ? count : 2;
        const rows = Math.ceil(count / columns);
        const groupedRows = [...Map.groupBy(studio.signatureElements, signature => signature.y + signature.height / 2).entries()];
        assert.equal(studio.signatureColumns(count), columns);
        assert.equal(groupedRows.length, rows);
        for (const [rowIndex, [, row]] of groupedRows.sort((first, second) => first[0] - second[0]).entries()) {
            const rowCount = Math.min(columns, count - rowIndex * columns);
            assert.equal(row.length, rowCount);
            const rowLeft = Math.min(...row.map(signature => signature.x));
            const rowRight = Math.max(...row.map(signature => signature.x + signature.width));
            assert.ok(Math.abs((rowLeft + rowRight) / 2 - 50) < 0.02, `${count} firmas en fila ${rowIndex}: ${rowLeft}, ${rowRight}`);
        }
        for (const signature of studio.signatureElements) {
            const marginX = studio.referenceMarginMm / studio.pageWidthMm * 100;
            const marginY = studio.referenceMarginMm / studio.pageHeightMm * 100;
            assert.ok(signature.x >= marginX - 0.01);
            assert.ok(signature.y >= marginY - 0.01);
            assert.ok(signature.x + signature.width <= 100 - marginX + 0.01);
            assert.ok(signature.y + signature.height <= 100 - marginY + 0.01);
        }
        assertNoOverlaps(studio.signatureElements);
        assert.deepEqual(studio.signatureElements.map(({ id, content, subtitle, manual_signature, styles }) => ({ id, content, subtitle, manual_signature, styles: JSON.parse(JSON.stringify(styles)) })), originalProperties);
    }
});

test('la fila incompleta de firmas siempre queda centrada aunque el bloque esté alineado a la izquierda', () => {
    const signatures = Array.from({ length: 5 }, (_, index) => element({ id: `signature-${index}`, type: 'signature_block' }));
    const { studio } = createStudio({
        initialSchema: { page: { signature_container: { content_alignment: 'start' } } },
        initialElements: signatures,
    });

    studio.fitSignatureBlock({ commit: false, recalculateDimensions: true });

    const lastRow = studio.signatureElements.slice(-1);
    assert.equal(lastRow.length, 1);
    assert.ok(Math.abs(lastRow[0].x + lastRow[0].width / 2 - 50) < 0.02);
});

test('agregar, editar y eliminar firmas vuelve a distribuir el mismo bloque sin perder propiedades', () => {
    const { studio, timers } = createStudio({ initialSchema: { layout_profile: 'blank' }, initialElements: [] });
    const signature = index => element({
        id: `signature-${index}`,
        type: 'signature_block',
        manual_signature: true,
        content: `Autoridad ${index}`,
        subtitle: `Cargo ${index}`,
        asset_id: 50 + index,
        asset_url: `/storage/firma-${index}.png`,
        styles: { signature_name_size: 13, signature_title_size: 10, signature_line_color: '#123456' },
    });

    for (let count = 1; count <= 6; count++) {
        studio.insertElement(signature(count));
        assert.equal(studio.signatureElements.length, count);
        assert.equal(studio.signatureColumns(count), count <= 3 ? count : 2);
    }

    const edited = studio.signatureElements[0];
    const originalDimensions = { width: edited.width, height: edited.height };
    edited.authority_name = 'Nombre actualizado';
    edited.authority_title = 'Cargo actualizado';
    studio.scheduleSignatureBlockFit();
    timers.advance(180);
    assert.deepEqual({ width: edited.width, height: edited.height }, originalDimensions);
    assert.equal(edited.authority_name, 'Nombre actualizado');
    assert.equal(edited.authority_title, 'Cargo actualizado');
    assert.equal(edited.asset_id, 51);
    assert.equal(edited.asset_url, '/storage/firma-1.png');
    assert.deepEqual(JSON.parse(JSON.stringify(edited.styles)), { signature_name_size: 13, signature_title_size: 10, signature_line_color: '#123456' });

    studio.deleteElement('signature-6');
    assert.equal(studio.signatureElements.length, 5);
    assert.equal(studio.signatureColumns(), 2);
    studio.deleteElement('signature-1');
    assert.equal(studio.signatureElements.length, 4);
    studio.deleteElement('signature-2');
    studio.deleteElement('signature-3');
    studio.deleteElement('signature-4');
    studio.deleteElement('signature-5');
    assert.equal(studio.signatureElements.length, 0);
    assert.equal(studio.signatureContainer, null);
});

test('ajustar firmas respeta las bloqueadas y mantiene sus propiedades', () => {
    const locked = element({
        id: 'locked-signature',
        type: 'signature_block',
        is_locked: true,
        x: 11,
        y: 80,
        width: 15,
        height: 6,
        name: 'Firma protegida',
        content: 'Autoridad bloqueada',
        subtitle: 'Cargo protegido',
        asset_id: 99,
        styles: { signature_name_size: 14, signature_line_color: '#654321' },
    });
    const { studio } = createStudio({ initialElements: [
        locked,
        ...[1, 2, 3].map(index => element({ id: `free-${index}`, type: 'signature_block', x: 20, y: 40 })),
    ] });
    const originalLocked = JSON.parse(JSON.stringify(studio.signatureElements[0]));

    studio.fitSignatureBlock({ commit: false, recalculateDimensions: true });

    assert.deepEqual(JSON.parse(JSON.stringify(studio.signatureElements[0])), originalLocked);
    assertNoOverlaps(studio.signatureElements);
    for (const signature of studio.signatureElements.filter(item => !item.is_locked)) {
        assertInsideSheet(signature);
    }
});

test('arrastrar la guía de firmas mueve el grupo conservando las posiciones relativas', () => {
    const { studio } = createStudio({ initialSchema: { layout_profile: 'blank' }, initialElements: [] });
    [1, 2, 3].forEach(index => studio.insertElement(element({ id: `signature-${index}`, type: 'signature_block' })));
    studio.schema.page.signature_container = {
        ...studio.signatureContainer,
        x_cm: 4,
        y_cm: 10,
        width_cm: 18,
        height_cm: 8,
        position: 'custom',
    };
    studio.fitSignatureBlock({ commit: false, preservePosition: true });
    const original = studio.signatureElements.map(({ id, x, y }) => ({ id, x, y }));
    const event = pointer({ clientX: 100, clientY: 100 });

    studio.beginSignatureContainerDrag(event);
    studio.handlePointerMove(pointer({ clientX: 141, clientY: 129 }));
    studio.handlePointerUp(pointer());

    const moved = studio.signatureElements.map(({ id, x, y }) => ({ id, x, y }));
    const deltaX = moved[0].x - original[0].x;
    const deltaY = moved[0].y - original[0].y;
    assert.ok(deltaX > 0);
    assert.ok(deltaY > 0);
    for (let index = 0; index < moved.length; index++) {
        assert.equal(moved[index].id, original[index].id);
        assert.ok(Math.abs(moved[index].x - original[index].x - deltaX) < 0.02);
        assert.ok(Math.abs(moved[index].y - original[index].y - deltaY) < 0.02);
    }
});

test('adaptar conserva la geometría de elementos bloqueados', () => {
    const locked = element({ id: 'locked', type: 'signature', is_locked: true, x: 40, y: 70, width: 20, height: 15 });
    const { studio } = createStudio({ initialSchema: { layout_profile: 'blank' }, initialElements: [locked] });
    studio.insertElement(element({ id: 'free', type: 'signature' }));
    const original = JSON.stringify(studio.elements[0]);

    studio.autoAdaptLayout('portrait');

    assert.equal(JSON.stringify(studio.elements[0]), original);
    assertInsideSheet(studio.elements[1]);
    assertNoOverlaps(studio.elements);
});

test('la observación de tamaño ajusta automáticamente y respeta un zoom manual posterior', () => {
    const { studio, observers, viewport } = createStudio();
    assert.equal(observers.length, 1);
    viewport.clientWidth = 300;
    viewport.clientHeight = 400;

    observers[0].callback();

    assert.ok(820 * studio.zoom / 100 <= 300);
    studio.setZoom(150);
    viewport.clientWidth = 250;
    observers[0].callback();
    assert.equal(studio.zoom, 150);
});

test('una salida limpia o un envío en curso no presentan alerta de cambios pendientes', () => {
    const { studio, window } = createStudio();
    const event = () => ({ preventDefault() { this.prevented = true; }, returnValue: undefined });
    const cleanEvent = event();

    window.dispatch('beforeunload', cleanEvent);

    assert.equal(cleanEvent.prevented, undefined);
    studio.name = 'Cambio pendiente';
    studio.markDirty();
    studio.isSaving = true;
    const savingEvent = event();
    window.dispatch('beforeunload', savingEvent);
    assert.equal(savingEvent.prevented, undefined);
});

test('cancelar la salida conserva la protección y aceptarla evita una segunda alerta al salir', () => {
    const { studio, window } = createStudio();
    studio.name = 'Cambio pendiente';
    studio.markDirty();
    let confirmations = 0;
    let accept = false;
    window.confirm = () => { confirmations++; return accept; };
    const event = () => ({ button: 0, preventDefault() { this.prevented = true; }, returnValue: undefined });
    const cancelled = event();

    assert.equal(studio.confirmLeave(cancelled), false);

    assert.equal(cancelled.prevented, true);
    assert.equal(studio.isDirty, true);
    const afterCancellation = event();
    window.dispatch('beforeunload', afterCancellation);
    assert.equal(afterCancellation.prevented, true);
    accept = true;
    const accepted = event();
    assert.equal(studio.confirmLeave(accepted), true);
    assert.equal(accepted.prevented, undefined);
    const afterAcceptance = event();
    window.dispatch('beforeunload', afterAcceptance);
    assert.equal(afterAcceptance.prevented, undefined);
    assert.equal(confirmations, 2);
    studio.description = 'Una edición posterior debe volver a estar protegida';
    studio.markDirty();
    const afterNewEdit = event();
    window.dispatch('beforeunload', afterNewEdit);
    assert.equal(afterNewEdit.prevented, true);
});

test('abrir el enlace de regreso en otra pestaña no desactiva la protección de la pestaña actual', () => {
    const { studio, window } = createStudio();
    studio.name = 'Edición abierta';
    studio.markDirty();
    let confirmations = 0;
    window.confirm = () => { confirmations++; return true; };

    const result = studio.confirmLeave({ metaKey: true, button: 0, preventDefault() { this.prevented = true; } });

    assert.equal(result, true);
    assert.equal(confirmations, 0);
    const event = { preventDefault() { this.prevented = true; }, returnValue: undefined };
    window.dispatch('beforeunload', event);
    assert.equal(event.prevented, true);
});

test('un error de red conserva la revisiÃ³n anterior y deja un respaldo sin afirmar guardado', async () => {
    let requests = 0;
    const fetch = async () => {
        requests++;
        throw new Error('Network unavailable');
    };
    const { studio, timers, indexedDB } = createStudio({}, { fetch });
    await studio.draftReady;
    studio.elements[0].content = 'Cambio pendiente durante una falla de red';
    studio.markDirty();
    timers.advance(1500);
    await flushMicrotasks();

    assert.equal(requests, 1);
    assert.equal(studio.saveStatus, 'error');
    assert.equal(studio.baseRevision, '0'.repeat(64));
    assert.equal(studio.isDirty, true);
    assert.equal(indexedDB.records.size, 1);
});

test('las modificaciones durante una solicitud se envian en serie con la revision confirmada', async () => {
    const requests = [];
    let activeRequests = 0;
    let maximumActiveRequests = 0;
    let resolveFirstRequest;
    const fetch = async (url, init) => {
        requests.push({ url, init });
        activeRequests++;
        maximumActiveRequests = Math.max(maximumActiveRequests, activeRequests);
        if (requests.length === 1) {
            return new Promise(resolve => {
                resolveFirstRequest = () => {
                    activeRequests--;
                    resolve({ ok: true, status: 200, json: async () => ({ revision: 'a'.repeat(64) }) });
                };
            });
        }
        activeRequests--;
        return { ok: true, status: 200, json: async () => ({ revision: 'b'.repeat(64) }) };
    };
    const { studio, timers } = createStudio({}, { fetch });
    await studio.draftReady;
    studio.elements[0].content = 'Primera modificacion';
    studio.markDirty();
    timers.advance(1500);
    await flushMicrotasks();
    assert.equal(requests.length, 1);

    studio.elements[0].content = 'Modificacion mas reciente';
    studio.markDirty();
    await studio.autoSave();
    assert.equal(requests.length, 1);
    assert.equal(activeRequests, 1);

    resolveFirstRequest();
    await flushMicrotasks();
    timers.advance(0);
    await flushMicrotasks();

    assert.equal(requests.length, 2);
    assert.equal(maximumActiveRequests, 1);
    assert.equal(JSON.parse(requests[1].init.body).expected_revision, 'a'.repeat(64));
    assert.ok(JSON.parse(requests[1].init.body).schema_json.includes('Modificacion mas reciente'));
    assert.equal(studio.baseRevision, 'b'.repeat(64));
    assert.equal(studio.saveStatus, 'saved');
});

test('beforeunload protege un documento sucio y destroy retira listeners y observer', () => {
    const { studio, window, observers } = createStudio();
    studio.name = 'Cambio no guardado';
    studio.markDirty();
    const event = { preventDefault() { this.prevented = true; }, returnValue: undefined };

    window.dispatch('beforeunload', event);

    assert.equal(event.prevented, true);
    assert.notEqual(event.returnValue, undefined);
    assert.ok(window.listenerCount > 0);
    assert.ok(observers.length > 0);
    studio.destroy();
    assert.equal(window.listenerCount, 0);
    assert.ok(observers.every(observer => observer.disconnected));
});

test('cambiar papel y orientaciÃ³n conserva la geometrÃ­a hasta que el usuario ejecuta autoajustar', () => {
    const original = element({ styles: { font_size: 19, color: '#123456' }, x: 18, y: 24, width: 31, height: 12 });
    const { studio } = createStudio({
        orientation: 'landscape', paperFormat: 'a4', paperFormats,
        initialSchema: { page: { paper_format: 'a4', orientation: 'landscape', width_mm: 297, height_mm: 210 } },
        initialElements: [original],
    });

    studio.paperFormat = 'legal';
    studio.orientation = 'portrait';
    const actualGeometry = (({ x, y, width, height, styles }) => ({ x, y, width, height, styles }))(studio.elements[0]);
    const originalGeometry = (({ x, y, width, height, styles }) => ({ x, y, width, height, styles }))(original);
    assert.deepEqual(JSON.parse(JSON.stringify(actualGeometry)), JSON.parse(JSON.stringify(originalGeometry)));
    assert.equal(studio.pageWidthMm, 215.9);
    assert.equal(studio.pageHeightMm, 355.6);
    assert.deepEqual(JSON.parse(JSON.stringify(studio.buildSchemaForSubmission().page)), { paper_format: 'legal', orientation: 'portrait', width_mm: 215.9, height_mm: 355.6 });
});
