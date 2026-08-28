<?php
/**
 * admin/includes/footer.php
 * Admin Master Footer
 */
?>
    </main>
  </div>
</div>

<script>
// Confirm dialog helper for dangerous actions
document.addEventListener("DOMContentLoaded", () => {
  document.querySelectorAll("[data-confirm]").forEach(btn => {
    btn.addEventListener("click", (e) => {
      const message = btn.getAttribute("data-confirm") || "Are you sure you want to proceed?";
      if (!confirm(message)) {
        e.preventDefault();
      }
    });
  });
});
</script>
</body>
</html>
