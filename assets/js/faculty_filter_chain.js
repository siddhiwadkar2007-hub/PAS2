/**
 * Practical Assessment System - Faculty Filter Chain Component
 * Standardized Cascading Chain:
 * Academic Year -> Class -> Semester -> Division -> Subject -> Batch -> Experiment -> Fetch
 */

function getOrCreateDisplayElem(targetElem, displayId, className = 'form-control bg-light fw-bold text-primary small') {
    if (!targetElem) return null;
    let disp = document.getElementById(displayId);
    if (!disp && targetElem.parentNode) {
        disp = document.createElement('input');
        disp.type = 'text';
        disp.id = displayId;
        disp.className = className;
        disp.readOnly = true;
        disp.style.display = 'none';
        targetElem.parentNode.insertBefore(disp, targetElem.nextSibling);
    }
    return disp;
}

function initFacultyFilterChain(options = {}) {
    const yearElem = document.getElementById(options.yearId || 'year_id');
    const classElem = document.getElementById(options.classCode || 'class_code');
    const semElem = document.getElementById(options.semId || 'sem_id');
    const divElem = document.getElementById(options.division || 'division');
    const subjectSelectElem = document.getElementById(options.subjectId || 'subject_id');
    const subjectDisplayElem = document.getElementById(options.subjectDisplayId || 'faculty_subject_display');
    const batchElem = document.getElementById(options.batchId || 'batch_id');
    const practicalElem = document.getElementById(options.practicalId || 'practical_id');

    const baseUrl = options.baseUrl || '../../';

    function updateSemesters(callback) {
        if (!semElem) {
            updateSubjects(callback);
            return;
        }
        const yearId = yearElem ? yearElem.value : 0;
        const classCode = classElem ? classElem.value : '';
        const currentSem = semElem.value;

        fetch(`${baseUrl}api/get_options.php?action=get_semesters&year_id=${yearId}&class_code=${classCode}`)
            .then(res => res.json())
            .then(data => {
                let html = '<option value="">-- Select Sem --</option>';
                if (Array.isArray(data)) {
                    data.forEach(s => {
                        const sel = (s.id == currentSem) ? 'selected' : '';
                        html += `<option value="${s.id}" ${sel}>${s.sem_label}</option>`;
                    });
                }
                semElem.innerHTML = html;
                updateSubjects(callback);
            })
            .catch(err => {
                console.error('Error fetching semesters:', err);
                updateSubjects(callback);
            });
    }

    function updateSubjects(callback) {
        const yearId = yearElem ? yearElem.value : 0;
        const semId = semElem ? semElem.value : 0;
        const classCode = classElem ? classElem.value : '';
        const division = divElem ? divElem.value : '';

        if (!subjectSelectElem && !subjectDisplayElem) return;

        let dispElem = subjectDisplayElem || (subjectSelectElem ? getOrCreateDisplayElem(subjectSelectElem, (subjectSelectElem.id || 'subject') + '_dynamic_display') : null);

        if (dispElem) {
            dispElem.value = 'Loading assigned subjects...';
        }

        fetch(`${baseUrl}api/get_options.php?action=get_subjects&year_id=${yearId}&sem_id=${semId}&class_code=${classCode}&division=${division}`)
            .then(res => res.json())
            .then(data => {
                const subjects = Array.isArray(data) ? data : [];
                let currentSubVal = subjectSelectElem ? subjectSelectElem.value : '';

                if (subjects.length === 1) {
                    // Only 1 subject assigned -> Auto-select and show read-only text (hide dropdown)
                    const sub = subjects[0];
                    const label = `${sub.subject_name} (${sub.subject_code})`;

                    if (subjectSelectElem) {
                        if (subjectSelectElem.tagName === 'SELECT') {
                            subjectSelectElem.innerHTML = `<option value="${sub.id}" selected>${label}</option>`;
                        }
                        subjectSelectElem.value = sub.id;
                    }

                    if (dispElem) {
                        dispElem.value = label;
                        dispElem.style.display = '';
                    }
                    if (subjectSelectElem && subjectSelectElem.tagName === 'SELECT') {
                        subjectSelectElem.style.display = 'none';
                    }
                } else if (subjects.length > 1) {
                    // Multiple subjects assigned -> Display dropdown containing ONLY assigned subjects
                    if (subjectSelectElem && subjectSelectElem.tagName === 'SELECT') {
                        let html = '<option value="">-- Select Subject --</option>';
                        let matched = false;
                        subjects.forEach(s => {
                            const sel = (s.id == currentSubVal) ? 'selected' : '';
                            if (sel) matched = true;
                            html += `<option value="${s.id}" ${sel}>${s.subject_name} (${s.subject_code})</option>`;
                        });
                        subjectSelectElem.innerHTML = html;
                        if (!matched) {
                            subjectSelectElem.value = '';
                        }
                        subjectSelectElem.style.display = '';
                    } else if (subjectSelectElem) {
                        let matched = subjects.find(s => s.id == currentSubVal);
                        if (!matched) subjectSelectElem.value = '';
                    }

                    if (dispElem) {
                        dispElem.style.display = 'none';
                    }
                } else {
                    // 0 subjects assigned
                    const noSubMsg = `No Subject Assigned for ${classCode || 'Class'} Div ${division || 'All'}`;
                    if (subjectSelectElem) {
                        if (subjectSelectElem.tagName === 'SELECT') {
                            subjectSelectElem.innerHTML = `<option value="">${noSubMsg}</option>`;
                        }
                        subjectSelectElem.value = '';
                    }
                    if (dispElem) {
                        dispElem.value = noSubMsg;
                        dispElem.style.display = '';
                        if (subjectSelectElem && subjectSelectElem.tagName === 'SELECT') {
                            subjectSelectElem.style.display = 'none';
                        }
                    } else if (subjectSelectElem && subjectSelectElem.tagName === 'SELECT') {
                        subjectSelectElem.style.display = '';
                    }
                }

                updateBatches(callback);
            })
            .catch(err => {
                console.error('Error fetching subjects:', err);
                updateBatches(callback);
            });
    }

    function updateBatches(callback) {
        if (!batchElem) return;
        const subId = subjectSelectElem ? subjectSelectElem.value : 0;
        const yearId = yearElem ? yearElem.value : 0;
        const semId = semElem ? semElem.value : 0;
        const classCode = classElem ? classElem.value : '';
        const division = divElem ? divElem.value : '';

        const currentBatchVal = batchElem.value;
        const batchDisplayElem = options.batchDisplayId ? document.getElementById(options.batchDisplayId) : getOrCreateDisplayElem(batchElem, (batchElem.id || 'batch') + '_dynamic_display');

        fetch(`${baseUrl}api/get_options.php?action=get_batches&subject_id=${subId}&year_id=${yearId}&sem_id=${semId}&class_code=${classCode}&division=${division}`)
            .then(res => res.json())
            .then(data => {
                const batches = Array.isArray(data) ? data : [];

                if (batches.length === 1) {
                    // Only 1 batch assigned -> Auto-select and show read-only text (hide dropdown)
                    const b = batches[0];
                    const label = b.batch_name;

                    if (batchElem.tagName === 'SELECT') {
                        batchElem.innerHTML = `<option value="${b.id}" selected>${label}</option>`;
                    }
                    batchElem.value = b.id;

                    if (batchDisplayElem) {
                        batchDisplayElem.value = label;
                        batchDisplayElem.style.display = '';
                    }
                    if (batchElem.tagName === 'SELECT') {
                        batchElem.style.display = 'none';
                    }
                } else if (batches.length > 1) {
                    // Multiple batches assigned -> Display dropdown containing ONLY assigned batches
                    if (batchElem.tagName === 'SELECT') {
                        let html = '<option value="0">-- Select Batch --</option>';
                        let matched = false;
                        batches.forEach(b => {
                            const sel = (b.id == currentBatchVal) ? 'selected' : '';
                            if (sel) matched = true;
                            html += `<option value="${b.id}" ${sel}>${b.batch_name}</option>`;
                        });
                        batchElem.innerHTML = html;
                        if (!matched && currentBatchVal !== "0" && currentBatchVal !== "") {
                            batchElem.value = "0";
                        }
                        batchElem.style.display = '';
                    }
                    if (batchDisplayElem) {
                        batchDisplayElem.style.display = 'none';
                    }
                } else {
                    // 0 batches assigned
                    if (batchElem.tagName === 'SELECT') {
                        batchElem.innerHTML = '<option value="0">All Batches</option>';
                        batchElem.style.display = '';
                    }
                    batchElem.value = '0';
                    if (batchDisplayElem) {
                        batchDisplayElem.style.display = 'none';
                    }
                }

                updateExperiments(callback);
            })
            .catch(err => {
                console.error('Error fetching batches:', err);
                updateExperiments(callback);
            });
    }

    function updateExperiments(callback) {
        if (!practicalElem) {
            if (typeof callback === 'function') callback();
            return;
        }
        const subId = subjectSelectElem ? subjectSelectElem.value : 0;
        const batchId = batchElem ? batchElem.value : 0;
        const division = divElem ? divElem.value : '';

        const currentPracVal = practicalElem.value;

        fetch(`${baseUrl}api/get_options.php?action=get_experiments&subject_id=${subId}&batch_id=${batchId}&division=${division}`)
            .then(res => res.json())
            .then(data => {
                let html = '<option value="0">All Experiments</option>';
                if (Array.isArray(data) && data.length > 0) {
                    data.forEach(p => {
                        const sel = (p.id == currentPracVal) ? 'selected' : '';
                        html += `<option value="${p.id}" ${sel}>Exp #${p.experiment_no}: ${p.experiment_title}</option>`;
                    });
                }
                practicalElem.innerHTML = html;
                if (typeof callback === 'function') callback();
            })
            .catch(err => {
                console.error('Error fetching experiments:', err);
                if (typeof callback === 'function') callback();
            });
    }

    // Attach Event Listeners
    if (yearElem) yearElem.addEventListener('change', () => updateSemesters());
    if (classElem) classElem.addEventListener('change', () => updateSemesters());
    if (semElem) semElem.addEventListener('change', () => updateSubjects());
    if (divElem) divElem.addEventListener('change', () => updateSubjects());
    if (subjectSelectElem) {
        subjectSelectElem.addEventListener('change', () => updateBatches());
    }
    if (batchElem) {
        batchElem.addEventListener('change', () => updateExperiments());
    }

    // Perform initial fetch on setup
    updateSubjects();

    return {
        updateSemesters,
        updateSubjects,
        updateBatches,
        updateExperiments
    };
}
