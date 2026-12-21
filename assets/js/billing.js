$(function () {
  const form = $("#billForm");
  if (!form.length) return;
  const cur = form.data("currency");
  const rows = $("#billItems tbody");
  let counter = rows.children().length;
  const num = (el) => parseFloat(el.val()) || 0;
  const money = (v) =>
    v.toLocaleString("en-IN", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });

  function recalc() {
    let sub = 0,
      disc = 0,
      tax = 0;
    rows.find(".bill-row").each(function () {
      const r = $(this);
      const gross =
        Math.round(
          num(r.find(".bill-quantity")) * num(r.find(".bill-price")) * 100,
        ) / 100;
      const d = Math.min(num(r.find(".bill-discount")), gross);
      const t =
        Math.round((gross - d) * num(r.find(".bill-tax_percent"))) / 100;
      r.find(".bill-line").text(money(gross - d + t));
      sub += gross;
      disc += d;
      tax += t;
    });
    $("#tSub").text(cur + money(sub));
    $("#tDisc").text("−" + cur + money(disc));
    $("#tTax").text(cur + money(tax));
    $("#tTotal").text(cur + money(sub - disc + tax));
  }

  function addRow() {
    const html = $("#rowTpl").html().replace(/__i__/g, counter++);
    rows.append(html);
    recalc();
  }
  $("#addRow").on("click", addRow);
  rows.on("click", ".bill-remove", function () {
    if (rows.children().length > 1) {
      $(this).closest("tr").remove();
      recalc();
    }
  });
  rows.on("input change", "input", recalc);
  rows.on("change", ".bill-service", function () {
    const o = $(this).find(":selected"),
      r = $(this).closest("tr");
    if (!o.val()) return;
    r.find(".bill-desc").val(o.data("name"));
    r.find(".bill-price").val(o.data("price"));
    r.find(".bill-tax_percent").val(o.data("tax"));
    recalc();
  });
  recalc();
});
