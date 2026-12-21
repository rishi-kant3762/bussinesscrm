$(function () {
  const csrf = $('meta[name="csrf-token"]').attr("content");
  const post = (url, data) =>
    $.ajax({
      method: "POST",
      url,
      data,
      dataType: "json",
      headers: { "X-CSRF-Token": csrf },
    });
  const fail = (x) =>
    Swal.fire({
      icon: "error",
      text:
        (x.responseJSON && x.responseJSON.message) ||
        "Request failed. Refresh and try again.",
    });
  const ask = (title, text) =>
    Swal.fire({
      title,
      text,
      icon: "warning",
      showCancelButton: true,
      confirmButtonText: "Yes, continue",
      confirmButtonColor: "#2563eb",
    }).then((r) => r.isConfirmed);

  $(".js-delete-one").on("click", function () {
    const b = $(this);
    ask("Delete this lead?").then(
      (ok) =>
        ok &&
        post(b.data("ajax"), { action: "delete", ids: [b.data("id")] })
          .done(() => {
            location.href = b.data("back");
          })
          .fail(fail),
    );
  });

  const $table = $("#leadsTable");
  if (!$table.length) return;
  const form = $("#filters"),
    endpoint = form.data("ajax"),
    selected = new Set();
  // Everything from the database is inserted with .text()/.attr(), never as raw HTML
  const el = (tag, cls, text) =>
    $("<" + tag + ">")
      .addClass(cls || "")
      .text(text == null ? "" : text);
  const cell = (...nodes) =>
    $("<div>")
      .append(...nodes)
      .html();
  const filters = () => Object.fromEntries(new FormData(form[0]));
  const refreshBulk = () => {
    $("#bulkCount").text(selected.size);
    $("#bulkBar").toggleClass("d-none", !selected.size);
  };

  $.fn.dataTable.ext.errMode = "none";
  const table = new DataTable($table[0], {
    serverSide: true,
    processing: true,
    searching: false,
    pageLength: 25,
    lengthMenu: [10, 25, 50, 100],
    autoWidth: false,
    order: [[7, "desc"]],
    language: {
      emptyTable: "No leads found. Add a lead or change the filters.",
    },
    ajax: {
      url: endpoint,
      type: "POST",
      headers: { "X-CSRF-Token": csrf },
      data: (d) => {
        d.filters = filters();
      },
    },
    columns: [
      {
        data: null,
        orderable: false,
        visible: $table.data("select") == 1,
        render: (d, t, r) =>
          cell(
            el("input", "form-check-input row-check").attr({
              type: "checkbox",
              value: r.id,
              "aria-label": "Select " + r.name,
            }),
          ),
      },
      {
        data: null,
        render: (d, t, r) =>
          cell(
            el("a", "fw-semibold text-decoration-none d-block", r.name).attr(
              "href",
              r.view,
            ),
            el(
              "small",
              "text-secondary",
              [r.code, r.company].filter(Boolean).join(" · "),
            ),
          ),
      },
      {
        data: null,
        orderable: false,
        render: (d, t, r) =>
          cell(el("div", "", r.phone), el("small", "text-secondary", r.email)),
      },
      {
        data: null,
        render: (d, t, r) =>
          cell(el("span", "badge", r.status).css("background-color", r.color)),
      },
      {
        data: null,
        render: (d, t, r) =>
          cell(
            el(
              "span",
              "badge " +
                {
                  high: "text-bg-danger",
                  medium: "text-bg-warning",
                  low: "text-bg-secondary",
                }[r.priority],
              r.priority,
            ),
          ),
      },
      { data: "budget", render: DataTable.render.text() },
      { data: "assigned", render: DataTable.render.text() },
      {
        data: "created",
        className: "text-nowrap",
        render: DataTable.render.text(),
      },
      {
        data: null,
        orderable: false,
        className: "text-nowrap",
        render: (d, t, r) => {
          const btn = (tag, icon, label) =>
            el(tag, "btn btn-sm btn-light me-1")
              .attr({ title: label, "aria-label": label })
              .append(el("i", "bi bi-" + icon));
          const nodes = [btn("a", "eye", "View").attr("href", r.view)];
          if (r.edit)
            nodes.push(btn("a", "pencil", "Edit").attr("href", r.edit));
          if (r.canDelete)
            nodes.push(
              btn("button", "trash", "Delete")
                .addClass("row-delete text-danger")
                .attr("data-id", r.id),
            );
          return cell(...nodes);
        },
      },
    ],
  });
  table.on("error.dt", () =>
    Swal.fire({
      icon: "error",
      text: "Could not load leads. Refresh the page.",
    }),
  );
  table.on("draw", () => {
    selected.clear();
    $("#checkAll").prop("checked", false);
    refreshBulk();
  });

  let timer;
  const reload = () => {
    clearTimeout(timer);
    timer = setTimeout(() => table.ajax.reload(), 300);
  };
  form
    .on("input change", reload)
    .on("submit", (e) => {
      e.preventDefault();
      reload();
    })
    .on("reset", () =>
      setTimeout(() => {
        form.find("input").val("");
        form.find("select").val("");
        reload();
      }),
    );

  $table.on("change", ".row-check", function () {
    this.checked ? selected.add(this.value) : selected.delete(this.value);
    refreshBulk();
  });
  $("#checkAll").on("change", function () {
    $table.find(".row-check").prop("checked", this.checked).trigger("change");
  });

  const run = (data) =>
    post(endpoint, data)
      .done((r) => {
        Swal.fire({
          icon: "success",
          text: r.message,
          timer: 1800,
          showConfirmButton: false,
        });
        table.ajax.reload(null, false);
      })
      .fail(fail);
  $("#bulkAssign").on("click", () => {
    const user = $("#bulkUser").val();
    if (user === "")
      return Swal.fire({ icon: "info", text: "Choose an employee first." });
    run({ action: "assign", user_id: user, ids: [...selected] });
  });
  $("#bulkDelete").on("click", () => {
    const ids = [...selected];
    ask("Delete " + ids.length + " lead(s)?").then(
      (ok) => ok && run({ action: "delete", ids }),
    );
  });
  $table.on("click", ".row-delete", function () {
    const id = $(this).data("id");
    ask("Delete this lead?").then(
      (ok) => ok && run({ action: "delete", ids: [id] }),
    );
  });

  $(".js-export").on("click", function () {
    location.href =
      form.data("export") +
      "?" +
      new URLSearchParams({ ...filters(), format: $(this).data("format") });
  });
});
