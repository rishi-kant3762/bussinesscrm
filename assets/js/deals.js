$(function () {
  const board = $(".kanban");
  if (!board.length) return;
  const csrf = $('meta[name="csrf-token"]').attr("content");
  const cur = board.data("currency");
  const fmt = (v) =>
    cur +
    Number(v).toLocaleString("en-IN", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });
  let dragged = null;

  function adjust(stage, dCount, dValue) {
    const col = board
      .find('.kbody[data-stage="' + stage + '"]')
      .closest(".kcol");
    const n = col.find(".kcount"),
      t = col.find(".ktotal");
    n.data("count", Number(n.data("count")) + dCount).text(n.data("count"));
    t.data("total", Number(t.data("total")) + dValue).text(
      fmt(t.data("total")),
    );
  }

  function move(card, stage, selectEl) {
    const from = card.closest(".kbody").data("stage");
    if (from === stage) return;
    $.ajax({
      method: "POST",
      url: board.data("ajax"),
      dataType: "json",
      headers: { "X-CSRF-Token": csrf },
      data: { action: "move", id: card.data("id"), stage: stage },
    })
      .done(() => {
        const v = Number(card.data("value"));
        board.find('.kbody[data-stage="' + stage + '"]').prepend(card);
        card.find(".kmove").val(stage);
        adjust(from, -1, -v);
        adjust(stage, 1, v);
      })
      .fail((x) => {
        card.find(".kmove").val(from);
        Swal.fire({
          icon: "error",
          text:
            (x.responseJSON && x.responseJSON.message) ||
            "Could not move the deal. Refresh and try again.",
        });
      });
  }

  board.on("change", ".kmove", function () {
    move($(this).closest(".kcard"), this.value);
  });
  if (board.data("edit") != 1) return;
  board
    .on("dragstart", ".kcard", function (e) {
      dragged = $(this);
      e.originalEvent.dataTransfer.setData("text/plain", "");
      $(this).addClass("dragging");
    })
    .on("dragend", ".kcard", function () {
      $(this).removeClass("dragging");
      $(".kbody").removeClass("over");
    })
    .on("dragover", ".kbody", function (e) {
      e.preventDefault();
      $(this).addClass("over");
    })
    .on("dragleave", ".kbody", function () {
      $(this).removeClass("over");
    })
    .on("drop", ".kbody", function (e) {
      e.preventDefault();
      $(this).removeClass("over");
      if (dragged) move(dragged, $(this).data("stage"));
      dragged = null;
    });
});
