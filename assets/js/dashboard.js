$(function () {
  const colors = [
    "#2563eb",
    "#0d9488",
    "#d97706",
    "#9333ea",
    "#dc2626",
    "#0891b2",
    "#65a30d",
    "#64748b",
  ];
  const types = { revenue: "bar", sales: "bar", source: "doughnut" };
  const state = (box, icon, text) =>
    box.html(
      $('<div class="empty">').append(
        $('<i class="bi">').addClass(icon),
        document.createTextNode(text),
      ),
    );

  $.getJSON(location.pathname, { chart_data: 1 })
    .done(function (res) {
      $("[data-chart]").each(function () {
        const box = $(this),
          id = box.data("chart"),
          d = res.charts[id];
        if (!d || d.empty) return state(box, "bi-bar-chart", "No data yet.");
        const canvas = $("<canvas>");
        box.empty().append(canvas);
        const round = types[id] === "doughnut";
        new Chart(canvas[0], {
          type: types[id],
          data: {
            labels: d.labels,
            datasets: [
              {
                label: id === "source" ? "Leads" : res.currency,
                data: d.values,
                backgroundColor: round ? colors : "#2563eb",
                borderRadius: round ? 0 : 6,
                maxBarThickness: 40,
              },
            ],
          },
          options: {
            maintainAspectRatio: false,
            plugins: { legend: { display: round, position: "bottom" } },
            scales: round
              ? {}
              : { y: { beginAtZero: true }, x: { grid: { display: false } } },
          },
        });
      });
    })
    .fail(() =>
      $("[data-chart]").each(function () {
        state(
          $(this),
          "bi-exclamation-circle",
          "Could not load chart. Refresh the page.",
        );
      }),
    );
});
