$(function () {
  const inv = $("#invoice_id"),
    amount = $("#amount"),
    hint = $("#pendingHint");
  if (!inv.length) return;
  const show = () => {
    const p = inv.find(":selected").data("pending");
    hint.text(
      p === undefined
        ? ""
        : "Pending: " +
            Number(p).toLocaleString("en-IN", { minimumFractionDigits: 2 }),
    );
    return p;
  };
  inv.on("change", function () {
    const p = show();
    if (p !== undefined && !amount.data("touched"))
      amount.val(Number(p).toFixed(2));
  });
  amount.on("input", () => amount.data("touched", true));
  if (show() !== undefined && !amount.val())
    amount.val(Number(show()).toFixed(2));
});
