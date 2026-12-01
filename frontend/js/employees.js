// 1. Fake data for now (later it will come from the database)
const employees = [
  { id: "EMP-001", name: "Leocario KORT", position: "Office Staff", department: "Operations", status: "Active" },
  { id: "EMP-002", name: "Wesley Amplayo", position: "Accountant", department: "Finance", status: "Active" },
  { id: "EMP-003", name: "Gop Austero", position: "Technician", department: "IT Department", status: "Active" }
];

// 2. Find the elements on the page using their id
const tableBody = document.getElementById("employeeTableBody");
const searchBox = document.getElementById("searchBox");

// 3. A function that draws one row for each employee
function showEmployees(list) {
  tableBody.innerHTML = "";               // clear the table first

  list.forEach(function (emp) {           // go through each employee
    const row = document.createElement("tr");
    row.innerHTML = `
      <td>${emp.id}</td>
      <td>${emp.name}</td>
      <td>${emp.position}</td>
      <td>${emp.department}</td>
      <td>${emp.status}</td>
    `;
    tableBody.appendChild(row);           // put the row inside the table
  });
}

// 4. Search: runs every time the user types
searchBox.addEventListener("input", function () {
  const text = searchBox.value.toLowerCase();

  const results = employees.filter(function (emp) {
    return emp.name.toLowerCase().includes(text) ||
           emp.id.toLowerCase().includes(text);
  });

  showEmployees(results);
});

// 5. Show everyone when the page first opens
showEmployees(employees);