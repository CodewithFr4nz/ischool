(() => {
  const rowsForFormat = (formatType = 'ilaw') => {
    const rowsByFormat = {
      ilaw: [['Session objectives', 'objectives'], ['I — Intentions', 'intentions'], ['L — Learning Experience', 'learningExperiences'], ['A — Assessing Learning', 'assessment'], ['W — Ways Forward', 'waysForward'], ['Teaching resources', 'resources'], ['Differentiation', 'differentiation'], ['Teacher reflection', 'reflection']],
      dlp: [['Learning objectives', 'objectives'], ['Subject matter / content', 'intentions'], ['Learning resources and materials', 'resources'], ['Learning procedure', 'learningExperiences'], ['Evaluation / assessment', 'assessment'], ['Assignment / follow-up', 'waysForward'], ['Learner support', 'differentiation'], ['Remarks and reflection', 'reflection']],
      dll: [['Objectives', 'objectives'], ['Content', 'intentions'], ['Learning resources', 'resources'], ['Procedures', 'learningExperiences'], ['Assessment', 'assessment'], ['Remarks / next steps', 'waysForward'], ['Reflection', 'reflection'], ['Learner support', 'differentiation']],
      matatag_exemplar: [['Learning objectives', 'objectives'], ['Content and context', 'intentions'], ['Learning experiences', 'learningExperiences'], ['Formative assessment', 'assessment'], ['Ways forward', 'waysForward'], ['Learning resources', 'resources'], ['Differentiation and learner support', 'differentiation'], ['Teacher reflection', 'reflection']],
      semi_detailed: [['Learning objectives', 'objectives'], ['Subject matter', 'intentions'], ['Materials', 'resources'], ['Learning procedure', 'learningExperiences'], ['Assessment', 'assessment'], ['Assignment / follow-up', 'waysForward'], ['Learner support', 'differentiation'], ['Teacher reflection', 'reflection']],
    };
    return rowsByFormat[formatType] || rowsByFormat.ilaw;
  };
  const readWordDocumentXml = async (file) => {
    if (file.size > 25 * 1024 * 1024) throw new Error('Choose a Word file smaller than 25 MB.');
    const buffer = await file.arrayBuffer();
    const view = new DataView(buffer);
    const bytes = new Uint8Array(buffer);
    const searchStart = Math.max(0, bytes.length - 65557);
    let endRecord = -1;
    for (let offset = bytes.length - 22; offset >= searchStart; offset--) {
      if (view.getUint32(offset, true) === 0x06054B50) { endRecord = offset; break; }
    }
    if (endRecord < 0) throw new Error('This file is not a readable Word document (.docx).');
    const entryCount = view.getUint16(endRecord + 10, true);
    let directoryOffset = view.getUint32(endRecord + 16, true);
    const decoder = new TextDecoder('utf-8');
    for (let entryIndex = 0; entryIndex < entryCount; entryIndex++) {
      if (directoryOffset + 46 > bytes.length || view.getUint32(directoryOffset, true) !== 0x02014B50) break;
      const flags = view.getUint16(directoryOffset + 8, true);
      const method = view.getUint16(directoryOffset + 10, true);
      const compressedSize = view.getUint32(directoryOffset + 20, true);
      const uncompressedSize = view.getUint32(directoryOffset + 24, true);
      const nameLength = view.getUint16(directoryOffset + 28, true);
      const extraLength = view.getUint16(directoryOffset + 30, true);
      const commentLength = view.getUint16(directoryOffset + 32, true);
      const localOffset = view.getUint32(directoryOffset + 42, true);
      const nameStart = directoryOffset + 46;
      const fileName = decoder.decode(bytes.subarray(nameStart, nameStart + nameLength)).replace(/\\/g, '/');
      directoryOffset += 46 + nameLength + extraLength + commentLength;
      if (fileName !== 'word/document.xml') continue;
      if (flags & 1) throw new Error('Password-protected Word files cannot be imported.');
      if (uncompressedSize > 25 * 1024 * 1024 || localOffset + 30 > bytes.length || view.getUint32(localOffset, true) !== 0x04034B50) {
        throw new Error('The Word document content is invalid or too large to import.');
      }
      const localNameLength = view.getUint16(localOffset + 26, true);
      const localExtraLength = view.getUint16(localOffset + 28, true);
      const dataStart = localOffset + 30 + localNameLength + localExtraLength;
      const compressedBytes = bytes.subarray(dataStart, dataStart + compressedSize);
      if (dataStart + compressedSize > bytes.length) throw new Error('The Word document is incomplete.');
      if (method === 0) return decoder.decode(compressedBytes);
      if (method === 8 && typeof DecompressionStream !== 'undefined') {
        try {
          const stream = new Blob([compressedBytes]).stream().pipeThrough(new DecompressionStream('deflate-raw'));
          const expanded = await new Response(stream).arrayBuffer();
          if (expanded.byteLength > 25 * 1024 * 1024) throw new Error('The Word document content is too large to import.');
          return decoder.decode(expanded);
        } catch (error) {
          if (error instanceof Error && error.message.includes('too large')) throw error;
          throw new Error('This browser could not read the compressed Word file. Save it as a .docx file and try again.');
        }
      }
      throw new Error('This Word file uses an unsupported compression format. Save it as a .docx file and try again.');
    }
    throw new Error('The Word file is missing its lesson-plan document content.');
  };
  const parseWordLessonPlan = (xml, sourcePlan) => {
    const wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    const documentXml = new DOMParser().parseFromString(xml, 'application/xml');
    if (documentXml.getElementsByTagName('parsererror').length) throw new Error('The Word document XML could not be read.');
    const body = documentXml.getElementsByTagNameNS(wordNamespace, 'body')[0];
    const table = documentXml.getElementsByTagNameNS(wordNamespace, 'tbl')[0];
    if (!body || !table) throw new Error('Use the editable Word draft downloaded from this lesson plan so its session table can be imported.');
    const readWordText = (node) => {
      if (node.nodeType === Node.TEXT_NODE) return node.nodeValue || '';
      if (node.nodeType !== Node.ELEMENT_NODE) return '';
      if (node.namespaceURI === wordNamespace) {
        if (node.localName === 't') return node.textContent || '';
        if (node.localName === 'tab') return '\t';
        if (node.localName === 'br' || node.localName === 'cr') return '\n';
        if (['del', 'moveFrom', 'pPr', 'rPr', 'tcPr', 'trPr', 'tblPr', 'tblGrid'].includes(node.localName)) return '';
      }
      return Array.from(node.childNodes).map(readWordText).join('');
    };
    const paragraphText = (paragraph) => readWordText(paragraph).replace(/\u00a0/g, ' ').trim();
    const paragraphs = Array.from(body.children).filter((child) => child.namespaceURI === wordNamespace && child.localName === 'p');
    const paragraphValues = paragraphs.map(paragraphText);
    const importedPlan = JSON.parse(JSON.stringify(sourcePlan));
    importedPlan.meta = { ...importedPlan.meta };
    if (paragraphValues[1]) importedPlan.meta.lessonTitle = paragraphValues[1];
    const headerParts = (paragraphValues[2] || '').split(/\s*·\s*/).map((value) => value.trim());
    if (headerParts[0]) {
      if (sourcePlan.meta.subject !== headerParts[0]) importedPlan.meta.subjectId = 0;
      importedPlan.meta.subject = headerParts[0];
    }
    if (headerParts[1]) importedPlan.meta.gradeLevel = headerParts[1];
    if (/^\d{4}-\d{2}-\d{2}$/.test(headerParts[2] || '')) importedPlan.meta.lessonDate = headerParts[2];
    const competency = paragraphValues.find((value) => /^Learning competency:/i.test(value));
    if (competency) importedPlan.meta.competency = competency.replace(/^Learning competency:\s*/i, '').trim();
    const topic = paragraphValues.find((value) => /^Content\s*\/\s*topic:/i.test(value));
    if (topic) importedPlan.meta.topic = topic.replace(/^Content\s*\/\s*topic:\s*/i, '').trim();
    const signoff = paragraphValues.find((value) => /(?:Prepared by|Checked by|Framework):/i.test(value)) || '';
    ['preparedBy', 'checkedBy', 'framework'].forEach((field) => {
      const label = { preparedBy: 'Prepared by', checkedBy: 'Checked by', framework: 'Framework' }[field];
      const pattern = new RegExp(`${label}:\\s*([\\s\\S]*?)(?=\\s*·\\s*(?:Prepared by|Checked by|Framework):|$)`, 'i');
      const match = signoff.match(pattern);
      if (match) importedPlan.meta[field] = match[1].trim();
    });
    const rows = Array.from(table.getElementsByTagNameNS(wordNamespace, 'tr'));
    const cellsForRow = (row) => Array.from(row.getElementsByTagNameNS(wordNamespace, 'tc')).filter((cell) => {
      let parent = cell.parentElement;
      while (parent && parent !== row) parent = parent.parentElement;
      return parent === row;
    });
    const cellLines = (cell) => Array.from(cell.getElementsByTagNameNS(wordNamespace, 'p'))
      .map(paragraphText)
      .flatMap((value) => value.split(/\r?\n/))
      .map((value) => value.trim())
      .filter(Boolean);
    const headerCells = cellsForRow(rows[0] || document.createElement('tr'));
    if (headerCells.length !== sourcePlan.sessions.length + 1) {
      throw new Error('The Word table must keep the same number of session columns as the lesson plan.');
    }
    const sessionHeaders = headerCells.slice(1).map((cell) => cellLines(cell).join(' '));
    importedPlan.sessions = sourcePlan.sessions.map((session, index) => {
      const header = sessionHeaders[index];
      const duration = header.match(/(?:·|–|-)\s*(\d+\s*(?:minutes?|mins?))/i)?.[1];
      return { ...session, duration: duration || session.duration, objectives: [...(session.objectives || [])] };
    });
    const normalizeLabel = (label) => label.toLowerCase().replace(/[—–]/g, '-').replace(/[^a-z0-9]+/g, ' ').trim();
    const fieldsByLabel = new Map(rowsForFormat(importedPlan.meta.formatType).map(([label, field]) => [normalizeLabel(label), field]));
    let updatedRows = 0;
    rows.slice(1).forEach((row) => {
      const cells = cellsForRow(row);
      const field = fieldsByLabel.get(normalizeLabel(cellLines(cells[0] || document.createElement('tc')).join(' ')));
      if (!field) return;
      if (cells.length !== headerCells.length) throw new Error('Keep the same number of session cells in every Word table row.');
      updatedRows++;
      importedPlan.sessions.forEach((session, index) => {
        const lines = cellLines(cells[index + 1] || document.createElement('tc'));
        if (field === 'objectives') {
          session.objectives = lines.map((line) => line.replace(/^\s*(?:[•●▪◦·]\s*|[-–]\s+|\d+[.)]\s+)/, '').trim()).filter(Boolean);
        } else {
          session[field] = lines.join('\n');
        }
      });
    });
    if (updatedRows !== fieldsByLabel.size) throw new Error('Keep the lesson-plan section labels and rows unchanged when editing in Word, then try importing again.');
    importedPlan.meta.lessonId = Number(sourcePlan.meta.lessonId) || 0;
    importedPlan.meta.workflowStatus = sourcePlan.meta.workflowStatus || 'draft';
    importedPlan.meta.approvalRecord = sourcePlan.meta.approvalRecord || null;
    return importedPlan;
  };

  const xmlEscape = (value) => String(value ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&apos;');
  const toParagraphs = (value, style = '') => String(value ?? '').split(/\n+/).map((line) => {
    const text = xmlEscape(line.trim());
    return `<w:p><w:pPr>${style ? `<w:pStyle w:val="${style}"/>` : ''}<w:spacing w:after="60"/></w:pPr><w:r><w:t xml:space="preserve">${text || ' '}</w:t></w:r></w:p>`;
  }).join('');
  const crc32 = (bytes) => {
    let crc = -1;
    for (const byte of bytes) {
      crc ^= byte;
      for (let bit = 0; bit < 8; bit++) crc = (crc >>> 1) ^ ((crc & 1) ? 0xEDB88320 : 0);
    }
    return (crc ^ -1) >>> 0;
  };
  const littleEndian = (size, values) => {
    const buffer = new ArrayBuffer(size);
    const view = new DataView(buffer);
    values.forEach(([offset, value, bytes]) => {
      if (bytes === 4) view.setUint32(offset, value >>> 0, true);
      else if (bytes === 2) view.setUint16(offset, value, true);
    });
    return new Uint8Array(buffer);
  };
  const createStoredZip = (files) => {
    const encoder = new TextEncoder();
    const localParts = [];
    const directoryParts = [];
    let localOffset = 0;
    files.forEach(({ name, content }) => {
      const nameBytes = encoder.encode(name);
      const body = encoder.encode(content);
      const checksum = crc32(body);
      const localHeader = littleEndian(30, [[0, 0x04034B50, 4], [4, 20, 2], [6, 0, 2], [8, 0, 2], [10, 0, 2], [12, 0, 2], [14, checksum, 4], [18, body.length, 4], [22, body.length, 4], [26, nameBytes.length, 2], [28, 0, 2]]);
      localParts.push(localHeader, nameBytes, body);
      const directoryHeader = littleEndian(46, [[0, 0x02014B50, 4], [4, 20, 2], [6, 20, 2], [8, 0, 2], [10, 0, 2], [12, 0, 2], [14, 0, 2], [16, checksum, 4], [20, body.length, 4], [24, body.length, 4], [28, nameBytes.length, 2], [30, 0, 2], [32, 0, 2], [34, 0, 2], [36, 0, 4], [42, localOffset, 4]]);
      directoryParts.push(directoryHeader, nameBytes);
      localOffset += localHeader.length + nameBytes.length + body.length;
    });
    const directoryOffset = localOffset;
    const directorySize = directoryParts.reduce((sum, part) => sum + part.length, 0);
    const end = littleEndian(22, [[0, 0x06054B50, 4], [4, 0, 2], [6, 0, 2], [8, files.length, 2], [10, files.length, 2], [12, directorySize, 4], [16, directoryOffset, 4], [20, 0, 2]]);
    return new Blob([...localParts, ...directoryParts, end], { type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' });
  };

  const downloadWordDocument = (payload, editableDraft = true) => {

    const sections = rowsForFormat(payload.meta.formatType);
    const labelWidth = 1550;
    const sessionWidth = Math.floor((16100 - labelWidth) / payload.sessions.length);
    const tableRows = [];
    const headerCells = [`<w:tc><w:tcPr><w:tcW w:w="${labelWidth}" w:type="dxa"/><w:shd w:fill="173D78"/></w:tcPr>${toParagraphs((payload.meta.formatLabel || 'LESSON PLAN').toUpperCase(), 'TableHeader')}</w:tc>`];
    payload.sessions.forEach((session, index) => headerCells.push(`<w:tc><w:tcPr><w:tcW w:w="${sessionWidth}" w:type="dxa"/><w:shd w:fill="173D78"/></w:tcPr>${toParagraphs(`SESSION ${index + 1} · ${session.duration}`, 'TableHeader')}</w:tc>`));
    tableRows.push(`<w:tr>${headerCells.join('')}</w:tr>`);
    sections.forEach(([label, field]) => {
      const cells = [`<w:tc><w:tcPr><w:tcW w:w="${labelWidth}" w:type="dxa"/><w:shd w:fill="EAF1FB"/></w:tcPr>${toParagraphs(label)}</w:tc>`];
      payload.sessions.forEach((session) => {
        const value = field === 'objectives' ? session.objectives.map((objective) => `• ${objective}`).join('\n') : session[field];
        cells.push(`<w:tc><w:tcPr><w:tcW w:w="${sessionWidth}" w:type="dxa"/></w:tcPr>${toParagraphs(value)}</w:tc>`);
      });
      tableRows.push(`<w:tr>${cells.join('')}</w:tr>`);
    });
    const meta = payload.meta;
    const approval = meta.approvalRecord || {};
    const approvalCells = [
      ['Prepared by:', approval.preparedBy || meta.preparedBy || 'Teacher', 'Teacher', approval.preparedAt || ''],
      ['Reviewed by:', approval.reviewedBy || approval.reviewStatus || 'Awaiting review', approval.reviewedBy ? 'Subject coordinator' : '', approval.reviewedAt || ''],
      ['Approved by:', approval.approvedBy || approval.approvalStatus || 'Awaiting approval', approval.approvedBy ? 'School head' : '', approval.approvedAt || ''],
    ].map(([label, name, role, date]) => {
      const dateLabel = date ? new Date(String(date).replace(' ', 'T')).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' }) : '';
      return `<w:tc><w:tcPr><w:tcW w:w="5366" w:type="dxa"/></w:tcPr>${toParagraphs(label)}<w:p><w:pPr><w:spacing w:after="40"/><w:pBdr><w:bottom w:val="single" w:sz="6" w:color="173D78"/></w:pBdr></w:pPr><w:r><w:t xml:space="preserve"> </w:t></w:r></w:p>${toParagraphs(name, 'Subtitle')}${toParagraphs(role)}${toParagraphs(dateLabel)}</w:tc>`;
    }).join('');
    const approvalTable = `${toParagraphs('PREPARATION AND APPROVAL RECORD', 'Title')}<w:tbl><w:tblPr><w:tblW w:w="16098" w:type="dxa"/><w:tblLayout w:type="fixed"/><w:tblBorders><w:insideV w:val="single" w:sz="8" w:color="FFFFFF"/></w:tblBorders></w:tblPr><w:tblGrid><w:gridCol w:w="5366"/><w:gridCol w:w="5366"/><w:gridCol w:w="5366"/></w:tblGrid><w:tr>${approvalCells}</w:tr></w:tbl>`;
    const contextRows = [
      ['Learning environment', meta.learningEnvironment],
      ['Available technology', meta.availableTechnology],
      ['Teaching skills and approaches', meta.teacherSkills],
      ['Cultural and language context', meta.culturalContext],
    ].filter(([, value]) => String(value || '').trim()).map(([label, value]) => toParagraphs(`${label}: ${value}`)).join('');
    const targetLabels = { support: 'Needs support', on_track: 'On track', extension: 'Ready for extension' };
    const targetSummary = Array.isArray(meta.readinessTargets) ? meta.readinessTargets.map((target) => targetLabels[target]).filter(Boolean).join(', ') : '';
    const readinessSummary = [
      `Class readiness: ${meta.readinessProfile || 'Mixed readiness'}`,
      targetSummary ? `Generated for: ${targetSummary}` : '',
      meta.readinessEvidence ? `Recent evidence: ${meta.readinessEvidence}` : '',
    ].filter(Boolean).join(' · ');
    const docXml = `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>${toParagraphs(meta.formatLabel || 'MATATAG ILAW DETAILED LESSON PLAN', 'Title')}${toParagraphs(meta.lessonTitle, 'Subtitle')}${toParagraphs([meta.subject, meta.gradeLevel, meta.lessonDate].filter(Boolean).join(' · '))}${toParagraphs(`Learning competency: ${meta.competency}`)}${toParagraphs(`Content / topic: ${meta.topic}`)}${toParagraphs([meta.preparedBy ? `Prepared by: ${meta.preparedBy}` : '', meta.checkedBy ? `Checked by: ${meta.checkedBy}` : '', meta.framework ? `Framework: ${meta.framework}` : ''].filter(Boolean).join('   ·   '))}${toParagraphs(readinessSummary)}${contextRows}<w:tbl><w:tblPr><w:tblW w:w="16100" w:type="dxa"/><w:tblLayout w:type="fixed"/><w:tblBorders><w:top w:val="single" w:sz="6" w:color="CBD5E1"/><w:left w:val="single" w:sz="6" w:color="CBD5E1"/><w:bottom w:val="single" w:sz="6" w:color="CBD5E1"/><w:right w:val="single" w:sz="6" w:color="CBD5E1"/><w:insideH w:val="single" w:sz="4" w:color="D7DEE8"/><w:insideV w:val="single" w:sz="4" w:color="D7DEE8"/></w:tblBorders></w:tblPr><w:tblGrid><w:gridCol w:w="${labelWidth}"/>${payload.sessions.map(() => `<w:gridCol w:w="${sessionWidth}"/>`).join('')}</w:tblGrid>${tableRows.join('')}</w:tbl><w:sectPr><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/><w:pgMar w:top="360" w:right="360" w:bottom="360" w:left="360" w:header="180" w:footer="180" w:gutter="0"/></w:sectPr></w:body></w:document>`;
    const contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/></Types>';
    const finalDocXml = docXml.replace('</w:tbl><w:sectPr>', `</w:tbl>${approvalTable}<w:sectPr>`);
    const rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>';
    const documentRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    const styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/><w:sz w:val="16"/></w:rPr></w:style><w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:rPr><w:b/><w:color w:val="173D78"/><w:sz w:val="30"/></w:rPr></w:style><w:style w:type="paragraph" w:styleId="Subtitle"><w:name w:val="Subtitle"/><w:basedOn w:val="Normal"/><w:rPr><w:b/><w:sz w:val="24"/></w:rPr></w:style><w:style w:type="paragraph" w:styleId="TableHeader"><w:name w:val="Table Header"/><w:basedOn w:val="Normal"/><w:rPr><w:b/><w:color w:val="FFFFFF"/><w:sz w:val="14"/></w:rPr></w:style></w:styles>';
    const blob = createStoredZip([
      { name: '[Content_Types].xml', content: contentTypes },
      { name: '_rels/.rels', content: rels },
      { name: 'word/document.xml', content: finalDocXml },
      { name: 'word/_rels/document.xml.rels', content: documentRels },
      { name: 'word/styles.xml', content: styles },
    ]);
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    const filename = (meta.lessonTitle || 'ilaw-lesson-plan').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '').toLowerCase() || 'ilaw-lesson-plan';
    link.download = `${filename}${editableDraft ? '-editable-draft' : ''}.docx`;
    document.body.append(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  };
  window.ilawWordDocument = { readWordDocumentXml, parseWordLessonPlan, downloadWordDocument };
})();
