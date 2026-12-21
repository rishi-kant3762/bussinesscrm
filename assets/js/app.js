$(function () {
  // Sidebar: collapse on desktop, slide-in on mobile
  try {
    if (localStorage.getItem("crm.collapsed") === "1")
      $("body").addClass("collapsed");
  } catch (e) {}
  $("#toggleSidebar").on("click", function () {
    if (window.matchMedia("(max-width: 991.98px)").matches)
      return $("body").toggleClass("open");
    $("body").toggleClass("collapsed");
    try {
      localStorage.setItem(
        "crm.collapsed",
        $("body").hasClass("collapsed") ? "1" : "0",
      );
    } catch (e) {}
  });
  $("#backdrop").on("click", () => $("body").removeClass("open"));

  const flash = $("#flash");
  if (flash.length)
    Swal.fire({
      icon: flash.data("type"),
      text: flash.data("message"),
      timer: 2500,
      showConfirmButton: false,
    });

  $(".js-confirm").on("submit", function (e) {
    e.preventDefault();
    const form = this;
    Swal.fire({
      title: $(form).data("title"),
      icon: "warning",
      showCancelButton: true,
      confirmButtonText: "Yes, continue",
      confirmButtonColor: "#2563eb",
    }).then((r) => {
      if (r.isConfirmed) form.submit();
    });
  });
  if ($.fn.select2) $(".js-select").select2({ width: "100%" });

  $(".js-logout").on("submit", function (e) {
    e.preventDefault();
    const form = this;
    Swal.fire({
      title: "Log out?",
      icon: "question",
      showCancelButton: true,
      confirmButtonText: "Log out",
      confirmButtonColor: "#2563eb",
    }).then((r) => {
      if (r.isConfirmed) form.submit();
    });
  });

  $(".js-permissions").on("submit", function (e) {
    e.preventDefault();
    const btn = $(this).find("button").prop("disabled", true);
    $.ajax({
      method: "POST",
      url: location.pathname,
      data: $(this).serialize(),
      dataType: "json",
      headers: { "X-CSRF-Token": $('meta[name="csrf-token"]').attr("content") },
    })
      .done((r) => Swal.fire({ icon: "success", text: r.message }))
      .fail((x) =>
        Swal.fire({
          icon: "error",
          text:
            (x.responseJSON && x.responseJSON.message) ||
            "Could not save. Refresh and try again.",
        }),
      )
      .always(() => btn.prop("disabled", false));
  });
});
