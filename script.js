/* 1. Tab switching (Bus / Train / Flight / Events / Attractions / Tour Guides) — also updates the
      hidden #search-type field and dynamically configures inputs */
const tabs = document.querySelectorAll(".tab");
const searchTypeInput = document.getElementById("search-type");
const fieldFrom = document.getElementById("field-from");
const labelFrom = document.getElementById("label-from");
const inputFrom = document.getElementById("from");
const fieldTo = document.getElementById("field-to");
const inputTo = document.getElementById("to");
const fieldDate = document.getElementById("field-date");
const labelDate = document.getElementById("label-date");
const fieldPassengers = document.getElementById("field-passengers");
const labelPassengers = document.getElementById("label-passengers");
const searchSubmitBtn = document.getElementById("search-submit-btn");

function updateSearchFormFields(tabType) {
  if (tabType === "attraction") {
    if (labelFrom) labelFrom.innerText = "City or Landmark";
    if (inputFrom) inputFrom.placeholder = "e.g. Islamabad, Faisal Mosque, Hunza";
    if (fieldTo) fieldTo.style.display = "none";
    if (inputTo) inputTo.required = false;
    if (fieldDate) fieldDate.style.display = "none";
    if (fieldPassengers) fieldPassengers.style.display = "none";
    if (searchSubmitBtn) searchSubmitBtn.innerText = "Explore Tourist Sights";
  } else if (tabType === "guide") {
    if (labelFrom) labelFrom.innerText = "City, Guide or Language";
    if (inputFrom) inputFrom.placeholder = "e.g. Lahore, Ahmed, English, Trekking";
    if (fieldTo) fieldTo.style.display = "none";
    if (inputTo) inputTo.required = false;
    if (fieldDate) fieldDate.style.display = "none";
    if (fieldPassengers) fieldPassengers.style.display = "none";
    if (searchSubmitBtn) searchSubmitBtn.innerText = "Find Certified Tour Guides";
  } else if (tabType === "event") {
    if (labelFrom) labelFrom.innerText = "City";
    if (inputFrom) inputFrom.placeholder = "e.g. Lahore, Karachi, Islamabad";
    if (fieldTo) fieldTo.style.display = "none";
    if (inputTo) inputTo.required = false;
    if (fieldDate) fieldDate.style.display = "flex";
    if (labelDate) labelDate.innerText = "Event date";
    if (fieldPassengers) fieldPassengers.style.display = "flex";
    if (labelPassengers) labelPassengers.innerText = "Passes / Quantity";
    if (searchSubmitBtn) searchSubmitBtn.innerText = "Search available events";
  } else {
    if (labelFrom) labelFrom.innerText = "From";
    if (inputFrom) inputFrom.placeholder = "";
    if (fieldTo) fieldTo.style.display = "flex";
    if (inputTo) inputTo.required = true;
    if (fieldDate) fieldDate.style.display = "flex";
    if (labelDate) labelDate.innerText = "Departure date";
    if (fieldPassengers) fieldPassengers.style.display = "flex";
    if (labelPassengers) labelPassengers.innerText = "Passengers";
    if (searchSubmitBtn) searchSubmitBtn.innerText = "Search available tickets";
  }
}

tabs.forEach(tab => {
  tab.addEventListener("click", () => {
    tabs.forEach(t => t.classList.remove("active"));
    tab.classList.add("active");
    const selectedTab = tab.dataset.tab;
    if (searchTypeInput) searchTypeInput.value = selectedTab;
    updateSearchFormFields(selectedTab);
  });
});

/* 2. Block past dates in the date picker */
const dateInput = document.getElementById("depart");
if (dateInput) {
  const today = new Date();
  const todayFormatted = today.getFullYear() + "-" +
    String(today.getMonth() + 1).padStart(2, "0") + "-" +
    String(today.getDate()).padStart(2, "0");
  dateInput.min = todayFormatted;
  dateInput.value = todayFormatted;
}

/* 3. Search form submit handling */
const searchForm = document.getElementById("search-form");
if (searchForm) {
  searchForm.addEventListener("submit", e => {
    const activeTab = document.querySelector(".tab.active") ? document.querySelector(".tab.active").dataset.tab : "bus";
    const query = document.getElementById("from") ? document.getElementById("from").value.trim() : "";

    if (activeTab === "event") {
      e.preventDefault();
      window.location.href = `events.php?city=${encodeURIComponent(query)}`;
    } else if (activeTab === "attraction") {
      e.preventDefault();
      window.location.href = `attractions.php?search=${encodeURIComponent(query)}`;
    } else if (activeTab === "guide") {
      e.preventDefault();
      window.location.href = `guides.php?search=${encodeURIComponent(query)}`;
    }
    // otherwise let the normal GET submit go to results.php
  });
}

/* 4. FAQ accordion */
const faqItems = document.querySelectorAll(".faq-item");
faqItems.forEach(item => {
  const question = item.querySelector(".faq-question");
  const answer = item.querySelector(".faq-answer");
  if (item.classList.contains("open")) answer.style.maxHeight = answer.scrollHeight + "px";

  question.addEventListener("click", () => {
    const wasOpen = item.classList.contains("open");
    faqItems.forEach(i => {
      i.classList.remove("open");
      i.querySelector(".faq-answer").style.maxHeight = null;
    });
    if (!wasOpen) {
      item.classList.add("open");
      answer.style.maxHeight = answer.scrollHeight + "px";
    }
  });
});

/* 5. Newsletter form now posts to index.php and is handled by PHP/MySQL —
      no client-side JS needed for it beyond the normal form submit. */

/* 6. Deals & promotions slider (click an arrow or dot, next slide comes in) */
const dealsTrack = document.getElementById("deals-track");
const dealsSlider = document.querySelector(".deals-slider");
const dealSlides = document.querySelectorAll(".deal-slide");
const dealDots = document.querySelectorAll(".deal-dot");
let dealIndex = 0;
let dealAutoTimer = null;

function showDeal(index) {
  if (!dealsTrack || !dealSlides.length) return;
  dealIndex = (index + dealSlides.length) % dealSlides.length; // wraps around at the ends
  dealsTrack.style.transform = `translateX(-${dealIndex * 100}%)`;
  dealDots.forEach((dot, i) => dot.classList.toggle("active", i === dealIndex));
}

const nextBtn = document.getElementById("deal-next");
const prevBtn = document.getElementById("deal-prev");

if (nextBtn) nextBtn.addEventListener("click", () => {
  showDeal(dealIndex + 1);
  resetAutoPlay();
});

if (prevBtn) prevBtn.addEventListener("click", () => {
  showDeal(dealIndex - 1);
  resetAutoPlay();
});

// Dot click handlers
dealDots.forEach((dot, i) => {
  dot.addEventListener("click", () => {
    showDeal(i);
    resetAutoPlay();
  });
});

// Auto-advance every 5 seconds
function startAutoPlay() {
  stopAutoPlay();
  dealAutoTimer = setInterval(() => {
    showDeal(dealIndex + 1);
  }, 5000);
}

function stopAutoPlay() {
  if (dealAutoTimer) {
    clearInterval(dealAutoTimer);
    dealAutoTimer = null;
  }
}

function resetAutoPlay() {
  stopAutoPlay();
  startAutoPlay();
}

if (dealsSlider) {
  dealsSlider.addEventListener("mouseenter", stopAutoPlay);
  dealsSlider.addEventListener("mouseleave", startAutoPlay);
  
  // Touch swipe support
  let touchStartX = 0;
  let touchEndX = 0;
  
  dealsSlider.addEventListener("touchstart", e => {
    touchStartX = e.changedTouches[0].screenX;
  }, { passive: true });
  
  dealsSlider.addEventListener("touchend", e => {
    touchEndX = e.changedTouches[0].screenX;
    if (touchStartX - touchEndX > 50) {
      showDeal(dealIndex + 1); // Swiped left
      resetAutoPlay();
    } else if (touchEndX - touchStartX > 50) {
      showDeal(dealIndex - 1); // Swiped right
      resetAutoPlay();
    }
  }, { passive: true });
  
  startAutoPlay();
}
