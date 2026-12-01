// 1. Fake data for now (later it will come from the database)
const employees = [
  { id: "EMP-001", name: "Juan Dela Cruz", position: "Office Staff", department: "Operations", status: "Active" },
  { id: "EMP-002", name: "Maria Santos", position: "Accountant", department: "Finance", status: "Active" },
  { id: "EMP-003", name: "Gop Austero", position: "Technician", department: "IT Department", status: "Active" }
];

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
      <td>${emp.name}</td>
      <td>${emp.position}</td>
      <td>${emp.department}</td>
      <td>${emp.status}</td>
    `;
    tableBody.appendChild(row);
  });
}

// 4. Search
searchBox.addEventListener("input", function () {
  const text = searchBox.value.toLowerCase();

  const results = employees.filter(function (emp) {
    return emp.name.toLowerCase().includes(text) ||
           emp.id.toLowerCase().includes(text);
  });

  showEmployees(results);
});

// 5. NEW: make a new ID like EMP-004
function makeNewId() {
  const number = employees.length + 1;
  return "EMP-" + String(number).padStart(3, "0");
}

// 6. NEW: show the form when Add Employee is clicked
addBtn.addEventListener("click", function () {
  employeeForm.hidden = false;
});

// 7. NEW: hide the form when Cancel is clicked
cancelBtn.addEventListener("click", function () {
  employeeForm.reset();
  employeeForm.hidden = true;
});

// 8. NEW: save the employee when the form is submitted
employeeForm.addEventListener("submit", function (event) {
  event.preventDefault();   // stop the page from reloading

  const newEmployee = {
    id: makeNewId(),
    name: document.getElementById("empName").value.trim(),
    position: document.getElementById("empPosition").value.trim(),
    department: document.getElementById("empDepartment").value,
    status: document.getElementById("empStatus").value
  };

  employees.push(newEmployee);   // add to the list
  searchBox.value = "";          // clear the search box
  showEmployees(employees);      // redraw the table

  employeeForm.reset();          // clear the form
  employeeForm.hidden = true;    // hide the form
});

// 9. Show everyone when the page first opens
showEmployees(employees);