/**
 * Page User List - Valiant Shade
 */

'use strict';

document.addEventListener('DOMContentLoaded', function (e) {
  let borderColor, bodyBg, headingColor;

  if (typeof config !== 'undefined' && config.colors) {
    borderColor = config.colors.borderColor;
    bodyBg = config.colors.bodyBg;
    headingColor = config.colors.headingColor;
  }

  const dt_user_table = document.querySelector('.datatables-users');
  const baseAppUrl = typeof baseUrl !== 'undefined' ? baseUrl : '/valiant-shade/';
  const userProfileUrl = userId => baseAppUrl + 'app/user/' + userId + '/profile';
  const dataUrl = baseAppUrl + 'app/user/list-data';
  const createUrl = baseAppUrl + 'app/user/create';
  const rolesUrl = baseAppUrl + 'app/roles';
  let availableRoles = [];
  const escapeHtml = value => String(value).replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[char]);

  const statusObj = {
    1: { title: 'Active', label: 'Active', class: 'bg-label-success' },
    2: { title: 'Pending', label: 'Pending', class: 'bg-label-warning' },
    0: { title: 'Inactive', label: 'Inactive', class: 'bg-label-secondary' },
    3: { title: 'Inactive', label: 'Inactive', class: 'bg-label-secondary' }
  };

  // Check if current authenticated user is an Admin
  let currentUserIsAdmin = typeof window.currentUserIsAdmin !== 'undefined' ? window.currentUserIsAdmin : false;

  // Users datatable
  let dt_user = null;
  if (dt_user_table) {
    dt_user = new DataTable(dt_user_table, {
      ajax: {
        url: dataUrl,
        dataSrc: function (json) {
          if (typeof json.is_admin !== 'undefined') {
            currentUserIsAdmin = json.is_admin;
            window.currentUserIsAdmin = json.is_admin;
          }
          availableRoles = json.roles || [];
          return json.data || [];
        }
      },
      columns: [
        { data: 'id' },
        { data: 'id', orderable: false, render: DataTable.render.select() },
        { data: 'full_name' },
        { data: 'role' },
        { data: 'current_character' },
        { data: 'status' },
        { data: 'id' }
      ],
      columnDefs: [
        {
          // Responsive control
          className: 'control',
          searchable: false,
          orderable: false,
          responsivePriority: 2,
          targets: 0,
          render: function () {
            return '';
          }
        },
        {
          // Checkboxes
          targets: 1,
          orderable: false,
          searchable: false,
          responsivePriority: 4,
          checkboxes: true,
          render: function () {
            return '<input type="checkbox" class="dt-checkboxes form-check-input">';
          },
          checkboxes: {
            selectAllRender: '<input type="checkbox" class="form-check-input">'
          }
        },
        {
          // User avatar + name + email
          targets: 2,
          responsivePriority: 3,
          render: function (data, type, full, meta) {
            if (type !== 'display') {
              return [full['full_name'], full['username'], full['email']].filter(Boolean).join(' ');
            }
            const name = escapeHtml(full['full_name'] || 'User');
            const email = escapeHtml(full['email'] || '');
            const states = ['primary', 'info', 'success', 'warning', 'danger'];
            const stateNum = Math.abs((name.charCodeAt(0) || 0) % states.length);
            const state = states[stateNum];
            let initials = (name.match(/\b\w/g) || []).map(char => char.toUpperCase());
            initials = ((initials.shift() || '') + (initials.pop() || '')).toUpperCase();
            if (!initials) initials = 'VS';
            const output = '<span class="avatar-initial rounded-circle bg-label-' + state + '">' + initials + '</span>';

            return `
              <div class="d-flex justify-content-start align-items-center user-name">
                <div class="avatar-wrapper">
                  <div class="avatar avatar-sm me-4">
                    ${output}
                  </div>
                </div>
                <div class="d-flex flex-column">
                  <a href="${userProfileUrl(full.id)}" class="text-heading text-truncate"><span class="fw-medium">${name}</span></a>
                  <small class="text-body-secondary">${email}</small>
                </div>
              </div>
            `;
          }
        },
        {
          // Dynamic Discord-style multi-roles
          targets: 3,
          render: function (data, type, full, meta) {
            const roles = full['roles'] || [];
            if (type !== 'display') {
              return roles.length ? roles.map(r => r.name).join(', ') : full['role'] || 'Player';
            }
            if (roles.length > 0) {
              const badgesHtml = roles.map(r => {
                const color = r.color || '#7367f0';
                return `<span class="badge rounded-pill d-inline-flex align-items-center gap-1_5 me-1 mb-1 px-2 py-1 shadow-xs" style="background-color: ${color}20; color: ${color}; border: 1px solid ${color}45; font-size: 0.75rem;" title="${escapeHtml(r.name)} (Authority: ${r.priority})"><span class="badge-dot-indicator rounded-circle" style="width: 6px; height: 6px; background-color: ${color}; display: inline-block;"></span> ${escapeHtml(r.name)}</span>`;
              }).join('');

              if (currentUserIsAdmin) {
                return `
                  <div class="d-flex flex-column gap-1">
                    <div class="d-flex flex-wrap align-items-center">${badgesHtml}</div>
                    <select class="form-select form-select-sm user-role-select mt-1" style="font-size: 0.75rem; padding: 0.2rem 0.5rem;" data-id="${full.id}" aria-label="Assign role">
                      <option value="" disabled selected>+ Add / Switch Role</option>
                      ${availableRoles.map(item => `<option value="${escapeHtml(item.slug)}">${escapeHtml(item.name)}</option>`).join('')}
                    </select>
                  </div>
                `;
              }
              return `<div class="d-flex flex-wrap align-items-center">${badgesHtml}</div>`;
            }

            const role = full['role'] || 'Player';
            return `<span class="badge bg-label-secondary">${escapeHtml(role)}</span>`;
          }
        },
        {
          // Aktif Karakter (Current Character)
          targets: 4,
          render: function (data, type, full, meta) {
            const character = (full['current_character'] || '').trim();
            const characters = full['characters'] || [];
            const userId = full['id'];
            if (type === 'sort') {
              const top = full['active_character'] || characters[0];
              return top ? String(top.level).padStart(2, '0') + ' ' + top.name : '';
            }
            if (type !== 'display') {
              return [character, ...characters.map(c => c.name)].filter(Boolean).join(' ');
            }
            // Character details come from the XP Tracker (same records as the XP Tracker page).
            const trackerLink = name => `${window.xpTrackerUrl || baseAppUrl + 'pages/xp-tracker'}?search=${encodeURIComponent(name)}`;
            const badge = c => c ? `<span class="badge bg-label-secondary ms-2 font-monospace" title="${escapeHtml(c.rank)} · ${Number(c.total_xp).toLocaleString()} XP">${escapeHtml(c.rank)} · Lv ${c.level}</span>` : '';
            if (character.length > 0) {
              const clearBtn = currentUserIsAdmin ? `
                <button type="button" class="btn btn-xs btn-text-danger btn-icon ms-1 p-0 delete-character" data-id="${userId}" data-name="${escapeHtml(character)}" title="Remove Active Character">
                  <i class="icon-base ti tabler-trash text-danger" style="font-size: 15px;"></i>
                </button>
              ` : '';
              const others = characters.length - (full['active_character'] ? 1 : 0);
              return `
                <span class="d-inline-flex align-items-center text-heading fw-semibold">
                  <span class="avatar avatar-xs rounded-circle bg-label-primary d-inline-flex align-items-center justify-content-center me-2" style="width:24px;height:24px;font-size:12px;">⚔️</span>
                  <a class="text-truncate text-heading" href="${trackerLink(character)}">${escapeHtml(character)}</a>
                  ${badge(full['active_character'])}
                  ${clearBtn}
                </span>
                ${others > 0 ? `<div class="small text-body-secondary">+${others} more in XP Tracker</div>` : ''}
              `;
            }
            if (characters.length > 0) {
              const shown = characters.slice(0, 2).map(c => `<a class="text-body" href="${trackerLink(c.name)}">${escapeHtml(c.name)}</a>${badge(c)}`).join('<br>');
              const more = characters.length > 2 ? `<div class="small text-body-secondary">+${characters.length - 2} more</div>` : '';
              return `<div class="small"><span class="text-body-secondary fst-italic d-block">No active character · XP Tracker:</span>${shown}${more}</div>`;
            }
            return '<span class="text-body-secondary fst-italic small">No Character</span>';
          }
        },
        {
          // Status
          targets: 5,
          render: function (data, type, full, meta) {
            const status = full['status'] ?? 2;
            const currentStatus = statusObj[status] || statusObj[2];
            if (type !== 'display') {
              return currentStatus.label;
            }

            return `
              <span class="badge ${currentStatus.class}" text-capitalized>
                ${currentStatus.label || currentStatus.title}
              </span>
            `;
          }
        },
        {
          // Actions - Only Admins can delete
          targets: -1,
          title: 'Actions',
          searchable: false,
          orderable: false,
          render: function (data, type, full, meta) {
            const userId = full['id'];
            let deleteBtnHtml = '';

            // Delete button only shown if Admin
            let accessBtnHtml = '';
            if (currentUserIsAdmin) {
              accessBtnHtml = `
                <a href="javascript:;" class="btn btn-text-primary rounded-pill waves-effect btn-icon user-access-btn me-1" data-id="${userId}" title="Roles & direct permissions">
                  <i class="icon-base ti tabler-key icon-22px"></i>
                </a>`;
              deleteBtnHtml = `
                <a href="javascript:;" class="btn btn-text-danger rounded-pill waves-effect btn-icon delete-record" data-id="${userId}" title="Delete">
                  <i class="icon-base ti tabler-trash icon-22px"></i>
                </a>
              `;
            }

            return `
              <div class="d-flex align-items-center">
                <a href="${userProfileUrl(userId)}" class="btn btn-text-secondary rounded-pill waves-effect btn-icon me-1" title="View Profile">
                  <i class="icon-base ti tabler-eye icon-22px"></i>
                </a>
                ${accessBtnHtml}
                ${deleteBtnHtml}
              </div>
            `;
          }
        }
      ],
      select: {
        style: 'multi',
        selector: 'td:nth-child(2)'
      },
      order: [[2, 'asc']],
      layout: {
        topStart: {
          rowClass: 'row m-3 my-0 justify-content-between',
          features: [
            {
              pageLength: {
                menu: [10, 25, 50, 100],
                text: '_MENU_'
              }
            }
          ]
        },
        topEnd: {
          features: [
            {
              search: {
                placeholder: 'Search User...',
                text: '_INPUT_'
              }
            },
            // Export and Add New User are administrator-only.
            ...(window.currentUserIsSiteAdmin ? [{
              buttons: [
                {
                  extend: 'collection',
                  className: 'btn btn-label-secondary dropdown-toggle waves-effect',
                  text: '<span class="d-flex align-items-center gap-2"><i class="icon-base ti tabler-upload icon-xs"></i> <span class="d-none d-sm-inline-block">Export</span></span>',
                  buttons: [
                    {
                      extend: 'print',
                      text: '<span class="d-flex align-items-center"><i class="icon-base ti tabler-printer me-1"></i>Print</span>',
                      className: 'dropdown-item',
                      exportOptions: { columns: [2, 3, 4, 5] }
                    },
                    {
                      extend: 'csv',
                      text: '<span class="d-flex align-items-center"><i class="icon-base ti tabler-file-text me-1"></i>CSV</span>',
                      className: 'dropdown-item',
                      exportOptions: { columns: [2, 3, 4, 5] }
                    },
                    {
                      extend: 'excel',
                      text: '<span class="d-flex align-items-center"><i class="icon-base ti tabler-file-spreadsheet me-1"></i>Excel</span>',
                      className: 'dropdown-item',
                      exportOptions: { columns: [2, 3, 4, 5] }
                    },
                    {
                      extend: 'pdf',
                      text: '<span class="d-flex align-items-center"><i class="icon-base ti tabler-file-description me-1"></i>PDF</span>',
                      className: 'dropdown-item',
                      exportOptions: { columns: [2, 3, 4, 5] }
                    },
                    {
                      extend: 'copy',
                      text: '<i class="icon-base ti tabler-copy me-1"></i>Copy',
                      className: 'dropdown-item',
                      exportOptions: { columns: [2, 3, 4, 5] }
                    }
                  ]
                },
                {
                  text: '<span class="d-flex align-items-center gap-2"><i class="icon-base ti tabler-plus icon-xs"></i> <span class="d-none d-sm-inline-block">Add New User</span></span>',
                  className: 'add-new btn btn-primary waves-effect waves-light',
                  attr: {
                    'data-bs-toggle': 'offcanvas',
                    'data-bs-target': '#offcanvasAddUser'
                  }
                }
              ]
            }] : [])
          ]
        },
        bottomStart: {
          rowClass: 'row mx-3 justify-content-between',
          features: ['info']
        },
        bottomEnd: 'paging'
      },
      language: {
        sLengthMenu: '_MENU_',
        search: '',
        searchPlaceholder: 'Search User...',
        info: 'Showing _START_ to _END_ of _TOTAL_ users',
        infoEmpty: 'No users found',
        infoFiltered: '(filtered from _MAX_ total users)',
        zeroRecords: 'No matching users found',
        paginate: {
          next: '<i class="icon-base ti tabler-chevron-right scaleX-n1-rtl icon-18px"></i>',
          previous: '<i class="icon-base ti tabler-chevron-left scaleX-n1-rtl icon-18px"></i>'
        }
      },
      responsive: {
        details: {
          display: DataTable.Responsive.display.modal({
            header: function (row) {
              const data = row.data();
              return 'User Details: ' + data['full_name'];
            }
          }),
          type: 'column',
          renderer: function (api, rowIdx, columns) {
            const data = columns
              .map(function (col) {
                return col.title !== ''
                  ? `<tr data-dt-row="${col.rowIndex}" data-dt-column="${col.columnIndex}">
                      <td class="fw-semibold">${col.title}:</td>
                      <td>${col.data}</td>
                    </tr>`
                  : '';
              })
              .join('');

            if (data) {
              const div = document.createElement('div');
              div.classList.add('table-responsive');
              const table = document.createElement('table');
              div.appendChild(table);
              table.classList.add('table');
              const tbody = document.createElement('tbody');
              tbody.innerHTML = data;
              table.appendChild(tbody);
              return div;
            }
            return false;
          }
        }
      },
      initComplete: function () {
        const api = this.api();
        // Filters compare the row data directly (role slugs, status codes, XP Tracker characters),
        // not the rendered HTML, so they cannot match role names inside the role dropdown.
        const filters = { role: '', status: '', character: '', rank: '' };
        const addSelect = (selector, id, options, key) => {
          const container = document.querySelector(selector);
          if (!container) return;
          const select = document.createElement('select');
          select.id = id;
          select.className = 'form-select';
          select.innerHTML = options.map(([value, label]) => `<option value="${escapeHtml(value)}">${escapeHtml(label)}</option>`).join('');
          container.appendChild(select);
          select.addEventListener('change', () => {
            filters[key] = select.value;
            api.draw();
          });
        };

        addSelect('.user_role', 'UserRoleFilter', [
          ['', 'All Roles'],
          ...availableRoles.map(role => [role.slug, role.name])
        ], 'role');
        addSelect('.user_status', 'UserStatusFilter', [
          ['', 'All Statuses'], ['1', 'Active'], ['2', 'Pending'], ['inactive', 'Inactive']
        ], 'status');
        addSelect('.user_character', 'UserCharacterFilter', [
          ['', 'All Characters'],
          ['active', 'Has active character'],
          ['tracker_only', 'XP Tracker characters, none active'],
          ['tracker', 'Has XP Tracker characters'],
          ['none', 'No characters']
        ], 'character');
        const trackerRanks = [...new Set(api.rows().data().toArray().flatMap(row => (row.characters || []).map(c => c.rank)))].sort();
        addSelect('.user_rank', 'UserRankFilter', [
          ['', 'All XP Tracker Ranks'], ...trackerRanks.map(rank => [rank, rank])
        ], 'rank');

        DataTable.ext.search.push(function (settings, searchData, index, row) {
          if (settings.nTable !== dt_user_table) return true;
          const roles = row.role_slugs || [];
          if (filters.role && !roles.includes(filters.role)) return false;

          const status = Number(row.status ?? 2);
          if (filters.status === 'inactive' && !(status === 0 || status === 3)) return false;
          if (filters.status && filters.status !== 'inactive' && status !== Number(filters.status)) return false;

          const characters = row.characters || [];
          const hasActive = (row.current_character || '').trim() !== '';
          if (filters.character === 'active' && !hasActive) return false;
          if (filters.character === 'tracker_only' && (hasActive || characters.length === 0)) return false;
          if (filters.character === 'tracker' && characters.length === 0) return false;
          if (filters.character === 'none' && (hasActive || characters.length > 0)) return false;

          if (filters.rank && !characters.some(c => c.rank === filters.rank)) return false;
          return true;
        });
      }
    });

    // Delete record event - Only Admin can delete
    document.addEventListener('click', function (e) {
      const deleteBtn = e.target.closest('.delete-record');
      if (deleteBtn) {
        e.preventDefault();

        if (!currentUserIsAdmin) {
          alert('Unauthorized action: Only Administrators can delete users.');
          return;
        }

        const userId = deleteBtn.getAttribute('data-id');
        if (!confirm('Are you sure you want to delete this user?')) {
          return;
        }

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        fetch(baseAppUrl + 'app/user/' + userId, {
          method: 'DELETE',
          headers: {
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
          }
        })
          .then(res => res.json())
          .then(res => {
            if (res.success) {
              dt_user.ajax.reload();
            } else {
              alert(res.message || 'Failed to delete user.');
            }
          })
          .catch(err => {
            console.error(err);
            alert('An error occurred.');
          });
      }
    });

    // Delete character event
    document.addEventListener('click', function (e) {
      const charBtn = e.target.closest('.delete-character');
      if (charBtn) {
        e.preventDefault();
        e.stopPropagation();

        const userId = charBtn.getAttribute('data-id');
        const charName = charBtn.getAttribute('data-name') || 'this character';
        if (!confirm(`Are you sure you want to remove active character "${charName}" from this user?`)) {
          return;
        }

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        fetch(baseAppUrl + 'app/user/' + userId + '/character', {
          method: 'DELETE',
          headers: {
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
          }
        })
          .then(res => res.json())
          .then(res => {
            if (res.success) {
              dt_user.ajax.reload(null, false);
            } else {
              alert(res.message || 'Failed to remove character.');
            }
          })
          .catch(err => {
            console.error(err);
            alert('An error occurred while removing the character.');
          });
      }
    });

    document.addEventListener('change', function (event) {
      const roleSelect = event.target.closest('.user-role-select');
      if (!roleSelect) return;

      const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      fetch(baseAppUrl + 'app/user/' + roleSelect.dataset.id + '/role', {
        method: 'PUT',
        headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ role: roleSelect.value })
      }).then(response => {
        if (!response.ok) throw new Error('Could not update user role.');
        return response.json();
      }).then(() => dt_user.ajax.reload(null, false)).catch(error => {
        alert(error.message);
        dt_user.ajax.reload(null, false);
      });
    });
  }

  const userAccessModal = document.getElementById('userAccessModal');
  if (userAccessModal) {
    const accessForm = document.getElementById('user-access-form');
    const accessUserId = document.getElementById('user-access-id');
    const accessRolesWrap = document.getElementById('user-access-roles');
    const accessPermsWrap = document.getElementById('user-access-permissions');
    const accessCsrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    document.addEventListener('click', event => {
      const btn = event.target.closest('.user-access-btn');
      if (!btn) return;
      const userId = btn.dataset.id;
      fetch(baseAppUrl + 'app/user/' + userId + '/access', { headers: { Accept: 'application/json' } })
        .then(r => r.json())
        .then(data => {
          if (!data.success) throw new Error('Unable to load user access.');
          accessUserId.value = userId;
          const assignedSlugs = (data.roles || []).map(r => r.slug);
          accessRolesWrap.innerHTML = availableRoles.map(role => `
            <label class="form-check">
              <input class="form-check-input" type="checkbox" name="roles[]" value="${escapeHtml(role.slug)}" ${assignedSlugs.includes(role.slug) ? 'checked' : ''}>
              <span class="form-check-label">${escapeHtml(role.name)}</span>
            </label>`).join('');
          const direct = data.direct_permissions || [];
          const flat = data.flat_permissions || {};
          accessPermsWrap.innerHTML = Object.entries(flat).map(([key, meta]) => `
            <label class="form-check">
              <input class="form-check-input" type="checkbox" name="direct_permissions[]" value="${escapeHtml(key)}" ${direct.includes(key) ? 'checked' : ''}>
              <span class="form-check-label">${escapeHtml(meta.name || key)}</span>
            </label>`).join('');
          bootstrap.Modal.getOrCreateInstance(userAccessModal).show();
        })
        .catch(err => alert(err.message));
    });

    accessForm?.addEventListener('submit', event => {
      event.preventDefault();
      const userId = accessUserId.value;
      const roles = Array.from(accessForm.querySelectorAll('[name="roles[]"]:checked')).map(i => i.value);
      const permissions = Array.from(accessForm.querySelectorAll('[name="direct_permissions[]"]:checked')).map(i => i.value);
      fetch(baseAppUrl + 'app/user/' + userId + '/role', {
        method: 'PUT',
        headers: { 'X-CSRF-TOKEN': accessCsrf, Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify({ roles, permissions })
      }).then(r => r.json().then(data => ({ ok: r.ok, data })))
        .then(({ ok, data }) => {
          if (!ok) throw new Error(data.message || 'Save failed.');
          bootstrap.Modal.getInstance(userAccessModal)?.hide();
          if (dt_user) dt_user.ajax.reload(null, false);
        })
        .catch(err => alert(err.message));
    });
  }

  const roleModal = document.getElementById('roleManagementModal');
  const roleForm = document.getElementById('role-form');
  if (roleModal && roleForm) {
    const roleList = document.getElementById('role-list');
    const permissionList = document.getElementById('role-permissions');
    const roleName = document.getElementById('role-name');
    const roleId = document.getElementById('role-id');
    const roleColor = document.getElementById('role-color');
    const roleColorHex = document.getElementById('role-color-hex');
    const roleIcon = document.getElementById('role-icon');
    const rolePriority = document.getElementById('role-priority');
    const roleDescription = document.getElementById('role-description');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    if (roleColor && roleColorHex) {
      roleColor.addEventListener('input', () => { roleColorHex.value = roleColor.value; });
      roleColorHex.addEventListener('input', () => { if (/^#[0-9A-Fa-f]{6}$/.test(roleColorHex.value)) roleColor.value = roleColorHex.value; });
    }

    const resetRoleForm = () => {
      roleForm.reset();
      roleId.value = '';
      if (roleColor) roleColor.value = '#7367f0';
      if (roleColorHex) roleColorHex.value = '#7367f0';
      if (roleIcon) roleIcon.value = 'ti tabler-shield';
      if (rolePriority) rolePriority.value = '10';
      if (roleDescription) roleDescription.value = '';
      roleForm.querySelectorAll('[name="permissions[]"]').forEach(input => { input.checked = false; });
    };

    const loadRoles = () => fetch(rolesUrl, { headers: { 'Accept': 'application/json' } })
      .then(response => {
        if (!response.ok) throw new Error('Unable to load roles.');
        return response.json();
      })
      .then(data => {
        const flat = data.flat_permissions || {};
        permissionList.innerHTML = Object.entries(flat).map(([key, meta]) => `
          <label class="form-check">
            <input class="form-check-input" type="checkbox" name="permissions[]" value="${escapeHtml(key)}">
            <span class="form-check-label">${escapeHtml(meta.name || key)}</span>
          </label>`).join('');
        roleList.innerHTML = (data.roles || []).map(role => {
          const color = role.color || '#7367f0';
          const icon = role.icon || 'ti tabler-shield';
          return `
          <div class="list-group-item d-flex align-items-center justify-content-between gap-2 p-2">
            <button type="button" class="btn btn-link text-start p-0 role-edit d-flex align-items-center gap-2 text-decoration-none" data-id="${role.id}">
              <span class="badge rounded-pill d-inline-flex align-items-center gap-1" style="background-color: ${color}20; color: ${color}; border: 1px solid ${color}45;">
                <i class="icon-base ${icon}" style="font-size: 0.8rem; color: ${color};"></i>
                ${escapeHtml(role.name)}
              </span>
              <small class="text-body-secondary">(P: ${role.priority ?? 10})</small>
            </button>
            ${role.is_system ? '<span class="badge bg-label-secondary" style="font-size: 0.65rem;">System</span>' : `<button type="button" class="btn btn-text-danger btn-icon role-delete" data-id="${role.id}" title="Delete role"><i class="icon-base ti tabler-trash"></i></button>`}
          </div>`;
        }).join('');
        roleList.dataset.roles = JSON.stringify(data.roles || []);
      });

    roleModal.addEventListener('show.bs.modal', () => loadRoles().catch(error => alert(error.message)));
    document.getElementById('new-role').addEventListener('click', resetRoleForm);

    roleList.addEventListener('click', event => {
      const editButton = event.target.closest('.role-edit');
      const deleteButton = event.target.closest('.role-delete');
      const roles = JSON.parse(roleList.dataset.roles || '[]');

      if (editButton) {
        const role = roles.find(item => String(item.id) === editButton.dataset.id);
        if (!role) return;
        resetRoleForm();
        roleId.value = role.id;
        roleName.value = role.name;
        if (roleColor) roleColor.value = role.color || '#7367f0';
        if (roleColorHex) roleColorHex.value = role.color || '#7367f0';
        if (roleIcon) roleIcon.value = role.icon || 'ti tabler-shield';
        if (rolePriority) rolePriority.value = role.priority ?? 10;
        if (roleDescription) roleDescription.value = role.description || '';
        roleForm.querySelectorAll('[name="permissions[]"]').forEach(input => { input.checked = (role.permissions || []).includes(input.value); });
      }

      if (deleteButton && confirm('Delete this role?')) {
        fetch(rolesUrl + '/' + deleteButton.dataset.id, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' } })
          .then(response => response.json().then(data => ({ response, data })))
          .then(({ response, data }) => {
            if (!response.ok) throw new Error(data.message || 'Unable to delete role.');
            loadRoles();
            if (dt_user) dt_user.ajax.reload(null, false);
          }).catch(error => alert(error.message));
      }
    });

    roleForm.addEventListener('submit', event => {
      event.preventDefault();
      const permissions = Array.from(roleForm.querySelectorAll('[name="permissions[]"]:checked')).map(input => input.value);
      const editing = Boolean(roleId.value);
      const payload = {
        name: roleName.value,
        color: roleColorHex ? roleColorHex.value : (roleColor ? roleColor.value : '#7367f0'),
        icon: roleIcon ? roleIcon.value : 'ti tabler-shield',
        priority: rolePriority ? parseInt(rolePriority.value, 10) : 10,
        description: roleDescription ? roleDescription.value : '',
        permissions
      };
      fetch(editing ? rolesUrl + '/' + roleId.value : rolesUrl, {
        method: editing ? 'PUT' : 'POST',
        headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      }).then(response => response.json().then(data => ({ response, data })))
        .then(({ response, data }) => {
          if (!response.ok) throw new Error(data.message || 'Unable to save role.');
          resetRoleForm();
          loadRoles();
          if (dt_user) dt_user.ajax.reload(null, false);
        }).catch(error => alert(error.message));
    });
  }

  // Layout formatting adjustments
  setTimeout(() => {
    const elementsToModify = [
      { selector: '.dt-buttons .btn', classToRemove: 'btn-secondary' },
      { selector: '.dt-search .form-control', classToRemove: 'form-control-sm' },
      { selector: '.dt-length .form-select', classToRemove: 'form-select-sm', classToAdd: 'ms-0' },
      { selector: '.dt-length', classToAdd: 'mb-md-6 mb-0' },
      {
        selector: '.dt-layout-end',
        classToRemove: 'justify-content-between',
        classToAdd: 'd-flex gap-md-4 justify-content-md-between justify-content-center gap-2 flex-wrap'
      },
      { selector: '.dt-buttons', classToAdd: 'd-flex gap-4 mb-md-0 mb-4' },
      { selector: '.dt-layout-table', classToRemove: 'row mt-2' },
      { selector: '.dt-layout-full', classToRemove: 'col-md col-12', classToAdd: 'table-responsive' }
    ];

    elementsToModify.forEach(({ selector, classToRemove, classToAdd }) => {
      document.querySelectorAll(selector).forEach(element => {
        if (classToRemove) {
          classToRemove.split(' ').forEach(className => element.classList.remove(className));
        }
        if (classToAdd) {
          classToAdd.split(' ').forEach(className => element.classList.add(className));
        }
      });
    });
  }, 100);

  // Add New User Form Validation & Submission
  const addNewUserForm = document.getElementById('addNewUserForm');
  if (addNewUserForm) {
    let fv = null;
    if (typeof FormValidation !== 'undefined') {
      fv = FormValidation.formValidation(addNewUserForm, {
        fields: {
          userFullname: {
            validators: {
              notEmpty: {
                message: 'Please enter full name'
              }
            }
          },
          userEmail: {
            validators: {
              notEmpty: {
                message: 'Please enter email address'
              },
              emailAddress: {
                message: 'Please enter a valid email address'
              }
            }
          }
        },
        plugins: {
          trigger: new FormValidation.plugins.Trigger(),
          bootstrap5: new FormValidation.plugins.Bootstrap5({
            eleValidClass: '',
            rowSelector: function (field, ele) {
              return '.form-control-validation';
            }
          }),
          submitButton: new FormValidation.plugins.SubmitButton(),
          autoFocus: new FormValidation.plugins.AutoFocus()
        }
      });
    }

    addNewUserForm.addEventListener('submit', function (e) {
      e.preventDefault();

      const proceedSubmit = () => {
        const formData = new FormData(addNewUserForm);
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch(createUrl, {
          method: 'POST',
          headers: {
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
          },
          body: formData
        })
          .then(res => res.json())
          .then(data => {
            if (data.success) {
              const offcanvasEl = document.getElementById('offcanvasAddUser');
              const offcanvas = bootstrap.Offcanvas.getInstance(offcanvasEl) || new bootstrap.Offcanvas(offcanvasEl);
              offcanvas.hide();
              addNewUserForm.reset();
              if (dt_user) {
                dt_user.ajax.reload();
              }
            } else {
              alert(data.message || 'Failed to create user.');
            }
          })
          .catch(err => {
            console.error(err);
            alert('An error occurred while creating the user.');
          });
      };

      if (fv) {
        fv.validate().then(status => {
          if (status === 'Valid') {
            proceedSubmit();
          }
        });
      } else {
        proceedSubmit();
      }
    });
  }
});
