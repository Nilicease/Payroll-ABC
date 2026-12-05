// 1. Load saved employees, or start with sample ones
const savedEmployees = localStorage.getItem("employees");

const employees = savedEmployees
  ? JSON.parse(savedEmployees)
  : [
      { id: "EMP-001", name: "Juan Dela Cruz", position: "Office Staff", department: "Operations", status: "Active" },
      { id: "EMP-002", name: "Maria Santos", position: "Accountant", department: "Finance", status: "Active" },
      { id: "EMP-003", name: "Gop Austero", position: "Technician", department: "IT Department", status: "Active" }
    ];

function saveEmployees() {
  localStorage.setItem("employees", JSON.stringify(employees));
}

// 2. Find the elements on the page
const tableBody = document.getElementById("employeeTableBody");
const searchBox = document.getElementById("searchBox");
const addBtn = document.getElementById("addBtn");
const cancelBtn = document.getElementById("cancelBtn");
const employeeForm = document.getElementById("employeeForm");

// 3. Draw the table
function showEmployees(list) {
  tableBody.innerHTML = "";

  list.forEach(function (emp) {
    const row = document.createElement("tr");
    row.innerHTML = `
      <td>${emp.id}</td>
      <td>
        <div class="name-cell">
          <span class="avatar-sm">${emp.name.charAt(0).toUpperCase()}</span>
          ${emp.name}
        </div>
      </td>
      <td>${emp.position}</td>
      <td>${emp.department}</td>
      <td><span class="badge ${emp.status.toLowerCase()}">${emp.status}</span></td>
    `;
    tableBody.appendChild(row);
  });
}

// 4. NEW: update the three summary cards
function updateStats() {
  document.getElementById("statTotal").textContent = employees.length;

  document.getElementById("statActive").textContent =
    employees.filter(function (emp) { return emp.status === "Active"; }).length;

  document.getElementById("statInactive").textContent =
    employees.filter(function (emp) { return emp.status === "Inactive"; }).length;
}

// 5. Search
searchBox.addEventListener("input", function () {
  const text = searchBox.value.toLowerCase();

  const results = employees.filter(function (emp) {
    return emp.name.toLowerCase().includes(text) ||
           emp.id.toLowerCase().includes(text);
  });

  showEmployees(results);
});

// 6. Make a new ID like EMP-004
function makeNewId() {
  const number = employees.length + 1;
  return "EMP-" + String(number).padStart(3, "0");
}

// 7. Show and hide the form
addBtn.addEventListener("click", function () {
  employeeForm.hidden = false;
});

cancelBtn.addEventListener("click", function () {
  employeeForm.reset();
  employeeForm.hidden = true;
});

// 8. Save a new employee
employeeForm.addEventListener("submit", function (event) {
  event.preventDefault();

  const newEmployee = {
    id: makeNewId(),
    name: document.getElementById("empName").value.trim(),
    position: document.getElementById("empPosition").value.trim(),
    department: document.getElementById("empDepartment").value,
    status: document.getElementById("empStatus").value
  };

  employees.push(newEmployee);
  saveEmployees();
  searchBox.value = "";
  showEmployees(employees);
  updateStats();

  employeeForm.reset();
  employeeForm.hidden = true;
});

// 9. When the page first opens
showEmployees(employees);
updateStats();