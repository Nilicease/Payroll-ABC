const savedEmployees = localStorage.getItem("employees");
const employees = savedEmployees
  ? JSON.parse(savedEmployees)
  : [
      { id: "EMP-001", name: "Juan Dela Cruz", position: "Office Staff", department: "Operations", status: "Active" },
      { id: "EMP-002", name: "Maria Santos", position: "Accountant", department: "Finance", status: "Active" },
      { id: "EMP-003", name: "Gop Austero", position: "Technician", department: "IT Department", status: "Active" }
    ];

const VIEW_ROLES = ["admin", "hr", "manager", "accountant"];
const MANAGE_ROLES = ["admin", "hr"];
const tableBody = document.getElementById("employeeTableBody");
const searchBox = document.getElementById("searchBox");
const departmentFilter = document.getElementById("departmentFilter");
const addBtn = document.getElementById("addBtn");
const employeeApp = document.getElementById("employeeApp");
const pageMessage = document.getElementById("pageMessage");
const actionsHeader = document.getElementById("actionsHeader");
const employeeDialog = document.getElementById("employeeDialog");
const employeeForm = document.getElementById("employeeForm");
const employeeFormTitle = document.getElementById("employeeFormTitle");
const employeeFormError = document.getElementById("employeeFormError");
const saveEmployeeBtn = document.getElementById("saveEmployeeBtn");
const empName = document.getElementById("empName");
const empPosition = document.getElementById("empPosition");
const empDepartment = document.getElementById("empDepartment");
const empStatus = document.getElementById("empStatus");
const deleteDialog = document.getElementById("deleteDialog");
const deleteMessage = document.getElementById("deleteMessage");
const deleteError = document.getElementById("deleteError");
const confirmDeleteBtn = document.getElementById("confirmDeleteBtn");
const userEmail = document.getElementById("userEmail");
const userRole = document.getElementById("userRole");
const userAvatar = document.getElementById("userAvatar");

let editingEmployeeId = null;
let employeeToTerminateId = null;
let currentUser = null;

function saveEmployees() {
  localStorage.setItem("employees", JSON.stringify(employees));
}

function showPageMessage(message) {
  pageMessage.textContent = message;
  pageMessage.hidden = false;
}

function showFormError(message) {
  employeeFormError.textContent = message;
  employeeFormError.hidden = false;
}

function showDeleteError(message) {
  deleteError.textContent = message;
  deleteError.hidden = false;
}

function updateUserDisplay(user) {
  userEmail.textContent = user.email;
  userRole.textContent = user.role.charAt(0).toUpperCase() + user.role.slice(1);
  userAvatar.textContent = user.email.charAt(0).toUpperCase();
}

async function verifyManagePermission() {
  const result = await PayrollApi.auth.whoAmI();
  const user = result.data;
  currentUser = user;
  updateUserDisplay(user);
  const canManage = MANAGE_ROLES.includes(user.role);
  addBtn.hidden = !canManage;
  actionsHeader.hidden = !canManage;
  renderEmployees();

  if (!MANAGE_ROLES.includes(user.role)) {
    const error = new Error("Only administrators and HR staff can manage employee records.");
    error.httpStatus = 403;
    throw error;
  }
  return user;
}

function makeOption(value, label) {
  const option = document.createElement("option");
  option.value = value;
  option.textContent = label;
  return option;
}

function populateDepartmentFilter() {
  const selectedDepartment = departmentFilter.value;
  const formDepartments = new Set(
    Array.from(empDepartment.options)
      .map((option) => option.value)
      .filter(Boolean)
  );
  const departments = new Set(formDepartments);

  employees.forEach((employee) => {
    if (!employee.department) return;
    departments.add(employee.department);

    if (!formDepartments.has(employee.department)) {
      empDepartment.appendChild(makeOption(employee.department, employee.department));
      formDepartments.add(employee.department);
    }
  });

  departmentFilter.replaceChildren(makeOption("", "All departments"));
  Array.from(departments)
    .sort()
    .forEach((department) => {
      departmentFilter.appendChild(makeOption(department, department));
    });

  departmentFilter.value = departments.has(selectedDepartment) ? selectedDepartment : "";
}

function makeCell(value) {
  const cell = document.createElement("td");
  cell.textContent = value;
  return cell;
}

function makeActionButton(label, className, employee, action) {
  const button = document.createElement("button");
  button.type = "button";
  button.className = className;
  button.textContent = label;
  button.setAttribute("aria-label", `${label} ${employee.name || employee.id}`);
  button.addEventListener("click", action);
  return button;
}

function showEmployees(list) {
  tableBody.replaceChildren();

  if (list.length === 0) {
    const row = document.createElement("tr");
    const cell = makeCell("No employees match your search.");
    cell.colSpan = currentUser && MANAGE_ROLES.includes(currentUser.role) ? 6 : 5;
    row.appendChild(cell);
    tableBody.appendChild(row);
    return;
  }

  list.forEach((employee, index) => {
    const row = document.createElement("tr");
    row.style.setProperty("--row-delay", `${Math.min(index, 8) * 25}ms`);
    const employeeId = String(employee.id);
    const name = String(employee.name || "");
    const nameCell = document.createElement("td");
    const nameContainer = document.createElement("div");
    const avatar = document.createElement("span");

    nameContainer.className = "name-cell";
    avatar.className = "avatar-sm";
    avatar.textContent = name.charAt(0).toUpperCase();
    nameContainer.append(avatar, document.createTextNode(name));
    nameCell.appendChild(nameContainer);

    const status = String(employee.status || "");
    const statusCell = document.createElement("td");
    const badge = document.createElement("span");
    badge.className = `badge badge-${status.toLowerCase()}`;
    badge.textContent = status;
    statusCell.appendChild(badge);

    row.append(
      makeCell(employeeId),
      nameCell,
      makeCell(String(employee.position || "")),
      makeCell(String(employee.department || "")),
      statusCell
    );

    if (currentUser && MANAGE_ROLES.includes(currentUser.role)) {
      const actionsCell = document.createElement("td");
      const actions = document.createElement("div");
      actions.className = "row-actions";
      const editButton = makeActionButton(
        "Edit",
        "btn-light btn-edit",
        employee,
        () => openEditDialog(employee.id)
      );
      actions.appendChild(editButton);

      if (employee.status !== "Terminated") {
        const deleteButton = makeActionButton(
          "Delete",
          "btn-danger btn-delete",
          employee,
          () => openDeleteDialog(employee.id)
        );
        actions.appendChild(deleteButton);
      }

      actionsCell.appendChild(actions);
      row.appendChild(actionsCell);
    }

    tableBody.appendChild(row);
  });
}

function renderEmployees() {
  const searchText = searchBox.value.trim().toLowerCase();
  const selectedDepartment = departmentFilter.value;
  const results = employees.filter((employee) => {
    const matchesSearch = [employee.name, employee.id, employee.position]
      .some((value) => String(value || "").toLowerCase().includes(searchText));
    const matchesDepartment =
      !selectedDepartment || employee.department === selectedDepartment;
    return matchesSearch && matchesDepartment;
  });

  showEmployees(results);
}

function updateStats() {
  document.getElementById("statTotal").textContent = employees.length;
  document.getElementById("statActive").textContent =
    employees.filter((employee) => employee.status === "Active").length;
  document.getElementById("statInactive").textContent =
    employees.filter((employee) => employee.status === "Inactive").length;
  document.getElementById("statTerminated").textContent =
    employees.filter((employee) => employee.status === "Terminated").length;
}

function refreshEmployeeList() {
  populateDepartmentFilter();
  renderEmployees();
  updateStats();
}

function makeNewId() {
  const number = employees.length + 1;
  return `EMP-${String(number).padStart(3, "0")}`;
}

function resetEmployeeForm() {
  employeeForm.reset();
  editingEmployeeId = null;
  employeeFormTitle.textContent = "Add Employee";
  saveEmployeeBtn.textContent = "Save";
  employeeFormError.textContent = "";
  employeeFormError.hidden = true;
}

async function openAddDialog() {
  try {
    await verifyManagePermission();
    resetEmployeeForm();
    employeeDialog.showModal();
  } catch (error) {
    showPageMessage(error.message);
  }
}

async function openEditDialog(id) {
  try {
    await verifyManagePermission();
    const employee = employees.find((item) => String(item.id) === String(id));
    if (!employee) throw new Error("The employee record could not be found.");

    editingEmployeeId = employee.id;
    empName.value = employee.name;
    empPosition.value = employee.position;
    empDepartment.value = employee.department;
    empStatus.value = employee.status;
    employeeFormTitle.textContent = "Edit Employee";
    saveEmployeeBtn.textContent = "Save Changes";
    employeeFormError.textContent = "";
    employeeFormError.hidden = true;
    employeeDialog.showModal();
  } catch (error) {
    showPageMessage(error.message);
  }
}

async function openDeleteDialog(id) {
  try {
    await verifyManagePermission();
    const employee = employees.find((item) => String(item.id) === String(id));
    if (!employee) throw new Error("The employee record could not be found.");

    employeeToTerminateId = employee.id;
    deleteMessage.textContent = `This will mark ${employee.name} as terminated.`;
    deleteError.textContent = "";
    deleteError.hidden = true;
    deleteDialog.showModal();
  } catch (error) {
    showPageMessage(makeAuthErrorMessage(error));
  }
}

function finishEmployeeDialog() {
  resetEmployeeForm();
}

function finishDeleteDialog() {
  employeeToTerminateId = null;
  deleteError.textContent = "";
  deleteError.hidden = true;
}

function closeDialogOnBackdrop(dialog, event) {
  if (event.target === dialog) dialog.close();
}

function makeAuthErrorMessage(error) {
  if (error.httpStatus === 401) {
    window.location.replace("index.html");
    return "Your session has expired. Redirecting to sign in.";
  }
  return error.message;
}

async function initializeEmployeesPage() {
  try {
    const result = await PayrollApi.auth.whoAmI();
    currentUser = result.data;
    if (!VIEW_ROLES.includes(currentUser.role)) {
      throw new Error("Your account is not authorized to view employee records.");
    }

    updateUserDisplay(currentUser);
    const canManage = MANAGE_ROLES.includes(currentUser.role);
    addBtn.hidden = !canManage;
    actionsHeader.hidden = !canManage;
    employeeApp.hidden = false;
    refreshEmployeeList();
  } catch (error) {
    showPageMessage(makeAuthErrorMessage(error));
  }
}

searchBox.addEventListener("input", renderEmployees);
departmentFilter.addEventListener("change", renderEmployees);
addBtn.addEventListener("click", openAddDialog);
document.getElementById("cancelBtn").addEventListener("click", () => employeeDialog.close());
document.getElementById("closeEmployeeDialog").addEventListener("click", () => employeeDialog.close());
document.getElementById("closeDeleteDialog").addEventListener("click", () => deleteDialog.close());
document.getElementById("cancelDeleteBtn").addEventListener("click", () => deleteDialog.close());
employeeDialog.addEventListener("close", finishEmployeeDialog);
deleteDialog.addEventListener("close", finishDeleteDialog);
employeeDialog.addEventListener("click", (event) => closeDialogOnBackdrop(employeeDialog, event));
deleteDialog.addEventListener("click", (event) => closeDialogOnBackdrop(deleteDialog, event));

employeeForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  saveEmployeeBtn.disabled = true;

  try {
    await verifyManagePermission();
    const fields = {
      name: empName.value.trim(),
      position: empPosition.value.trim(),
      department: empDepartment.value,
      status: empStatus.value
    };

    if (editingEmployeeId !== null) {
      const index = employees.findIndex(
        (employee) => String(employee.id) === String(editingEmployeeId)
      );
      if (index === -1) throw new Error("The employee record could not be found.");
      const previousEmployee = employees[index];
      employees[index] = { ...previousEmployee, ...fields };
      try {
        saveEmployees();
      } catch (error) {
        employees[index] = previousEmployee;
        throw error;
      }
    } else {
      const employee = { id: makeNewId(), ...fields };
      employees.push(employee);
      try {
        saveEmployees();
      } catch (error) {
        employees.pop();
        throw error;
      }
    }

    employeeDialog.close();
    refreshEmployeeList();
    showPageMessage("Employee record saved.");
  } catch (error) {
    showFormError(makeAuthErrorMessage(error));
  } finally {
    saveEmployeeBtn.disabled = false;
  }
});

confirmDeleteBtn.addEventListener("click", async () => {
  if (employeeToTerminateId === null) return;
  confirmDeleteBtn.disabled = true;

  try {
    await verifyManagePermission();
    const employee = employees.find(
      (item) => String(item.id) === String(employeeToTerminateId)
    );
    if (!employee) throw new Error("The employee record could not be found.");

    const previousStatus = employee.status;
    employee.status = "Terminated";
    try {
      saveEmployees();
    } catch (error) {
      employee.status = previousStatus;
      throw error;
    }

    deleteDialog.close();
    refreshEmployeeList();
    showPageMessage(`${employee.name} has been marked as terminated.`);
  } catch (error) {
    showDeleteError(makeAuthErrorMessage(error));
  } finally {
    confirmDeleteBtn.disabled = false;
  }
});

initializeEmployeesPage();
