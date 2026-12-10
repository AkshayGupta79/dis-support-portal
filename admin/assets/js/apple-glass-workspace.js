/**
 * DIS-TICKET: Apple macOS Liquid Glass Workspace Engine
 * Zero-dependency, lightweight, high-performance interactions
 */

(function () {
  'use strict';

  // State keys
  var STORAGE_KEY = 'dis_ticket_ui_mode';
  var CURRENT_MODE = localStorage.getItem(STORAGE_KEY) || 'glass';

  // Initialize UI Mode on DOM Ready
  document.addEventListener('DOMContentLoaded', function () {
    initUIMode();
    initFeedFilters();
    initTicketSelection();
    initDualModeComposer();
    initAttachmentHandlers();
  });

  /**
   * 1. UI MODE TOGGLE (Glass Workspace vs Classic Table)
   */
  window.toggleDisUIMode = function () {
    var newMode = (CURRENT_MODE === 'glass') ? 'classic' : 'glass';
    setUIMode(newMode);
  };

  function setUIMode(mode) {
    CURRENT_MODE = mode;
    localStorage.setItem(STORAGE_KEY, mode);
    applyUIMode(mode);
  }

  function initUIMode() {
    applyUIMode(CURRENT_MODE);
  }

  function applyUIMode(mode) {
    var glassView = document.getElementById('glass-workspace-view');
    var classicView = document.getElementById('classic-table-view');
    var toggleBtns = document.querySelectorAll('.dis-topbar-mode-toggle');

    if (mode === 'glass') {
      if (glassView) glassView.style.display = 'flex';
      if (classicView) classicView.style.display = 'none';
      toggleBtns.forEach(function (btn) {
        btn.classList.add('active-glass');
        btn.classList.remove('active-classic');
        btn.innerHTML = '<i class="ri-macbook-line fs-14 text-primary"></i> <span class="mode-text">Glass View</span> <span class="mode-badge">Active</span>';
        btn.title = 'Click to switch to Classic Table View';
      });
    } else {
      if (glassView) glassView.style.display = 'none';
      if (classicView) classicView.style.display = 'block';
      toggleBtns.forEach(function (btn) {
        btn.classList.add('active-classic');
        btn.classList.remove('active-glass');
        btn.innerHTML = '<i class="ri-table-line fs-14 text-muted"></i> <span class="mode-text">Classic Table</span> <span class="mode-badge">Active</span>';
        btn.title = 'Click to switch to Apple Glass Workspace';
      });
    }
  }

  /**
   * 2. SEARCH & FEED FILTERING
   */
  function initFeedFilters() {
    var searchInput = document.getElementById('dis-ticket-search');
    var ticketCards = document.querySelectorAll('.dis-ticket-card');
    var navItems = document.querySelectorAll('.dis-nav-item');

    // Realtime Search
    if (searchInput) {
      searchInput.addEventListener('input', function (e) {
        var query = e.target.value.toLowerCase().trim();
        ticketCards.forEach(function (card) {
          var searchText = card.getAttribute('data-search') || '';
          if (query === '' || searchText.toLowerCase().indexOf(query) !== -1) {
            card.style.display = 'block';
          } else {
            card.style.display = 'none';
          }
        });
        updateVisibleCount();
      });
    }

    // Nav Queue & Team Click
    navItems.forEach(function (item) {
      item.addEventListener('click', function () {
        navItems.forEach(function (el) { el.classList.remove('active'); });
        item.classList.add('active');

        var filterType = item.getAttribute('data-filter-type');
        var filterVal = item.getAttribute('data-filter-val');

        ticketCards.forEach(function (card) {
          var show = true;
          if (filterType === 'team') {
            if (filterVal !== 'all') {
              show = (card.getAttribute('data-team-id') === filterVal || card.getAttribute('data-team-name') === filterVal);
            }
          } else if (filterType === 'queue') {
            if (filterVal === 'my') {
              show = (card.getAttribute('data-is-my') === '1');
            } else if (filterVal === 'unassigned') {
              show = (card.getAttribute('data-assigned-id') === '0');
            } else if (filterVal === 'sla_at_risk') {
              show = (card.getAttribute('data-sla-status') === 'breach' || card.getAttribute('data-sla-status') === 'warn');
            } else if (filterVal === 'closed') {
              show = (card.getAttribute('data-status') === '2');
            }
          } else if (filterType === 'priority') {
            show = (card.getAttribute('data-priority') === filterVal);
          }

          card.style.display = show ? 'block' : 'none';
        });

        updateVisibleCount();
      });
    });
  }

  function updateVisibleCount() {
    var visibleCards = document.querySelectorAll('.dis-ticket-card[style*="display: block"], .dis-ticket-card:not([style*="display: none"])');
    var countBadge = document.getElementById('dis-feed-count');
    if (countBadge) {
      countBadge.textContent = visibleCards.length + ' tickets';
    }
  }

  /**
   * 3. ACTIVE TICKET SELECTION & WORKSPACE POPULATION
   */
  function initTicketSelection() {
    var ticketCards = document.querySelectorAll('.dis-ticket-card');
    if (ticketCards.length === 0) return;

    ticketCards.forEach(function (card) {
      card.addEventListener('click', function () {
        ticketCards.forEach(function (c) { c.classList.remove('selected'); });
        card.classList.add('selected');

        var ticketDataStr = card.getAttribute('data-ticket-json');
        if (ticketDataStr) {
          try {
            var data = JSON.parse(ticketDataStr);
            loadTicketIntoWorkspace(data);
          } catch (err) {
            console.error('Error parsing ticket JSON:', err);
          }
        }
      });
    });

    // Auto-select first ticket if none selected
    var firstVisible = document.querySelector('.dis-ticket-card');
    if (firstVisible) {
      firstVisible.click();
    }
  }

  function loadTicketIntoWorkspace(ticket) {
    // Update Header
    var headerId = document.getElementById('dis-active-ticket-id');
    var headerTitle = document.getElementById('dis-active-ticket-title');
    var headerStage = document.getElementById('dis-active-stage-badge');
    var headerPriority = document.getElementById('dis-active-priority-badge');
    var headerSla = document.getElementById('dis-active-sla-badge');
    var headerLink = document.getElementById('dis-active-full-link');

    if (headerId) headerId.textContent = ticket.ticket_id;
    if (headerTitle) headerTitle.textContent = (ticket.device_brand ? (ticket.device_brand + ' ' + (ticket.device_model || '')) : (ticket.call_type_name || 'Ticket Details'));
    if (headerStage) {
      headerStage.innerHTML = '<i class="' + (ticket.call_type_icon || 'ri-phone-line') + ' me-1"></i>' + (ticket.call_type_name || 'Fresh Call');
      headerStage.style.backgroundColor = ticket.call_type_color || '#0284c7';
    }
    if (headerLink) {
      headerLink.href = 'ticket_history.php?ticket_id=' + encodeURIComponent(ticket.ticket_id);
    }

    // Update Forms
    var hiddenTids = document.querySelectorAll('input[name="ticket_id"], #assign_ticket_id');
    hiddenTids.forEach(function (inp) {
      inp.value = ticket.ticket_id;
    });

    // Update Client Context
    var clientName = document.getElementById('dis-context-client-name');
    var clientCompany = document.getElementById('dis-context-client-company');
    var clientContact = document.getElementById('dis-context-client-contact');
    var deviceSpecs = document.getElementById('dis-context-device-specs');
    var slaHours = document.getElementById('dis-context-sla-hours');

    if (clientName) clientName.textContent = (ticket.owner_fname || ticket.u_fname || 'N/A') + ' ' + (ticket.owner_lname || ticket.u_lname || '');
    if (clientCompany) clientCompany.textContent = (ticket.owner_company || ticket.u_company_name || 'Individual Client');
    if (clientContact) clientContact.textContent = (ticket.u_mobile || ticket.mobile || 'Contact on file');
    if (deviceSpecs) deviceSpecs.textContent = (ticket.device_brand || 'Standard') + ' ' + (ticket.device_model || '') + ' ' + (ticket.device_serial ? '(' + ticket.device_serial + ')' : '');
    if (slaHours) slaHours.textContent = ticket.hours_open ? (ticket.hours_open + 'h open') : 'Active';

    // Update Timeline Feed
    renderTimelineForTicket(ticket);
  }

  function renderTimelineForTicket(ticket) {
    var feed = document.getElementById('dis-workspace-timeline');
    if (!feed) return;

    feed.innerHTML = '';
    var logs = ticket.logs || [];

    if (logs.length === 0) {
      feed.innerHTML = '<div class="text-center py-5 text-muted"><i class="ri-chat-1-line fs-32 mb-2 d-block"></i>No conversation messages yet. Post a reply below!</div>';
      return;
    }

    logs.forEach(function (msg) {
      var isInternal = (msg.message && msg.message.indexOf('[INTERNAL NOTE]') !== -1);
      var utype = (msg.user_type || '').trim();
      var author = 'System';
      if (utype === 'Admin') author = msg.a_username || 'Admin';
      else if (utype === 'Manager') author = (msg.m_fname ? (msg.m_fname + ' ' + msg.m_lname) : 'Staff');
      else if (utype === 'User') author = (msg.u_fname ? (msg.u_fname + ' ' + msg.u_lname) : 'Client');

      var bubble = document.createElement('div');
      bubble.className = 'dis-chat-bubble ' + (isInternal ? 'dis-chat-internal' : 'dis-chat-public');

      var cleanMsg = msg.message.replace(/\[INTERNAL NOTE\]\s*/g, '');

      var html = '';
      if (isInternal) {
        html += '<div class="dis-internal-banner"><i class="ri-lock-line"></i> Internal Note - Visible Only to Team</div>';
      }
      html += '<div class="dis-chat-author"><span>' + escapeHtml(author) + ' <small class="text-muted fw-normal">(' + escapeHtml(utype) + ')</small></span></div>';
      html += '<div class="dis-chat-content">' + cleanMsg + '</div>';
      html += '<div class="dis-chat-time">' + escapeHtml(msg.date_time || '') + '</div>';

      bubble.innerHTML = html;
      feed.appendChild(bubble);
    });

    feed.scrollTop = feed.scrollHeight;
  }

  /**
   * 4. DUAL-MODE COMPOSER (Public Reply vs Internal Note)
   */
  function initDualModeComposer() {
    var publicTab = document.getElementById('dis-mode-public');
    var internalTab = document.getElementById('dis-mode-internal');
    var composerBox = document.getElementById('dis-composer-box');
    var isInternalInput = document.getElementById('dis-is-internal-note');
    var textarea = document.getElementById('dis-composer-text');
    var sendBtn = document.getElementById('dis-composer-send-btn');

    if (!publicTab || !internalTab || !composerBox) return;

    publicTab.addEventListener('click', function () {
      publicTab.classList.add('active-public');
      internalTab.classList.remove('active-internal');
      composerBox.classList.remove('internal-mode');
      if (isInternalInput) isInternalInput.value = '0';
      if (textarea) textarea.placeholder = 'Type a public reply to client... (Shift + Enter for new line)';
      if (sendBtn) sendBtn.innerHTML = '<i class="ri-send-plane-2-line"></i> <span>Send Reply</span>';
    });

    internalTab.addEventListener('click', function () {
      internalTab.classList.add('active-internal');
      publicTab.classList.remove('active-public');
      composerBox.classList.add('internal-mode');
      if (isInternalInput) isInternalInput.value = '1';
      if (textarea) textarea.placeholder = '🔒 Add confidential internal note for the team (client cannot see this)...';
      if (sendBtn) sendBtn.innerHTML = '<i class="ri-lock-line"></i> <span>Save Note</span>';
    });
  }

  /**
   * 5. ATTACHMENT HANDLERS
   */
  function initAttachmentHandlers() {
    var photoBtn = document.getElementById('dis-attach-photo-btn');
    var photoInput = document.getElementById('dis-chat-image-input');
    var pdfBtn = document.getElementById('dis-attach-pdf-btn');
    var pdfInput = document.getElementById('dis-chat-pdf-input');

    if (photoBtn && photoInput) {
      photoBtn.addEventListener('click', function () { photoInput.click(); });
    }
    if (pdfBtn && pdfInput) {
      pdfBtn.addEventListener('click', function () { pdfInput.click(); });
    }
  }

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

})();
