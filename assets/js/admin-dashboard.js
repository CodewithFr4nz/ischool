(() => {
    const directoryNode = document.getElementById('admin-school-directory-data');
    const districtSelect = document.getElementById('admin-school-district');
    const schoolSelect = document.getElementById('admin-school-select');
    if (!directoryNode || !districtSelect || !schoolSelect) return;

    let schools = [];
    try {
        schools = JSON.parse(directoryNode.textContent || '[]');
    } catch {
        schoolSelect.innerHTML = '<option value="">School directory could not be loaded</option>';
        return;
    }

    const initiallySelectedSchool = schoolSelect.dataset.selectedSchool || '';
    const renderSchools = (preferredSchoolId = '') => {
        const district = districtSelect.value;
        schoolSelect.replaceChildren();

        if (!district) {
            schoolSelect.add(new Option('Choose a district first', ''));
            schoolSelect.disabled = true;
            return;
        }

        const districtSchools = schools
            .filter((school) => school.district === district)
            .sort((first, second) => first.school_name.localeCompare(second.school_name));
        schoolSelect.add(new Option(districtSchools.length ? 'Choose a school' : 'No schools in this district', ''));

        districtSchools.forEach((school) => {
            schoolSelect.add(new Option(`${school.school_name} · ID ${school.school_id}`, school.school_id));
        });

        schoolSelect.disabled = districtSchools.length === 0;
        if (preferredSchoolId && districtSchools.some((school) => school.school_id === preferredSchoolId)) {
            schoolSelect.value = preferredSchoolId;
        }
    };

    districtSelect.addEventListener('change', () => renderSchools());
    renderSchools(initiallySelectedSchool);
})();
