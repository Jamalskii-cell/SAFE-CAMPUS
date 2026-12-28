(() => {
  const page = document.body.dataset.page;
  document.querySelectorAll("[data-nav]").forEach((link) => {
    if (link.dataset.nav === page) link.setAttribute("aria-current", "page");
  });

  const menu = document.querySelector(".menu-toggle");
  const nav = document.querySelector("#main-nav");
  if (menu && nav)
    menu.addEventListener("click", () => {
      const open = menu.getAttribute("aria-expanded") !== "true";
      menu.setAttribute("aria-expanded", String(open));
      nav.classList.toggle("open", open);
    });

  const profileContent = document.querySelector("#staff-profile-content");
  if (profileContent) {
    const loading = document.querySelector("#staff-profile-loading");
    const guest = document.querySelector("#staff-profile-guest");
    const message = document.querySelector("#staff-profile-message");
    const profileLink = document.querySelector("#staff-profile-link");
    const studentRecordsLink = document.querySelector("#staff-student-records-link");
    const logoutButton = document.querySelector("#staff-logout");
    const adminList = document.querySelector("#staff-admin-list");
    const createAdminForm = document.querySelector("#create-admin-form");
    const createAdminMessage = document.querySelector("#create-admin-message");
    const showGuest = (text) => {
      loading.hidden = true;
      profileContent.hidden = true;
      guest.hidden = false;
      message.textContent = text;
      profileLink.hidden = true;
      studentRecordsLink.hidden = true;
      logoutButton.hidden = true;
    };

    requestJson("/api/staff/session")
      .then(async ({ authenticated, username }) => {
        loading.hidden = true;
        if (!authenticated) {
          showGuest("Sign in to the local staff portal to view your account.");
          return;
        }
        const displayedUsername = username || "Staff member";
        document.querySelector("#staff-profile-username").textContent =
          displayedUsername;
        document.querySelector("#staff-profile-username-detail").textContent =
          displayedUsername;
        document.querySelector("#staff-profile-avatar").textContent =
          displayedUsername.slice(0, 1).toUpperCase();
        profileContent.hidden = false;
        profileLink.hidden = false;
        studentRecordsLink.hidden = false;
        logoutButton.hidden = false;
        await loadAdmins();
      })
      .catch((error) => {
        showGuest(`Cannot connect to the local server: ${error.message}`);
      });

    logoutButton.addEventListener("click", async () => {
      try {
        await requestJson("/api/staff/logout", { method: "POST" });
        showGuest("You have signed out. Sign in again to view your profile.");
        menu?.setAttribute("aria-expanded", "false");
        nav?.classList.remove("open");
      } catch (error) {
        message.textContent = error.message;
      }
    });

    async function loadAdmins() {
      adminList.textContent = "Loading admin accounts...";
      try {
        const { admins } = await requestJson("/api/staff/admins");
        adminList.replaceChildren();
        if (admins.length === 0) {
          adminList.textContent = "No admin accounts are configured.";
          return;
        }
        admins.forEach((admin) => {
          const item = document.createElement("article");
          item.className = "staff-admin-item";
          const username = document.createElement("b");
          username.textContent = admin.username;
          const created = document.createElement("span");
          created.textContent = `Created ${new Date(admin.createdAt).toLocaleDateString()}`;
          item.append(username, created);
          adminList.append(item);
        });
      } catch (error) {
        adminList.textContent = error.message;
      }
    }

    const studentLookupForm = document.querySelector("#student-lookup-form");
    const studentLookupMessage = document.querySelector("#student-lookup-message");
    const studentRecordForm = document.querySelector("#student-record-form");
    let studentRecordIsNew = false;

    studentLookupForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      if (!studentLookupForm.reportValidity()) return;
      const matricNumber = new FormData(studentLookupForm).get("matricNumber").trim();
      studentRecordForm.hidden = true;
      studentLookupMessage.textContent = "Searching student records...";
      try {
        const { student } = await requestJson(
          `/api/staff/students?matric=${encodeURIComponent(matricNumber)}`,
        );
        showStudentRecord(student, false);
        studentLookupMessage.textContent = "Student record found.";
      } catch (error) {
        if (error.status !== 404) {
          studentLookupMessage.textContent = error.message;
          return;
        }
        showStudentRecord({
          matricNumber,
          fullName: "",
          department: "",
          email: "",
          phone: "",
        }, true);
        studentLookupMessage.textContent =
          "No record found. Enter the student details to create one.";
      }
    });

    function showStudentRecord(student, isNew) {
      studentRecordIsNew = isNew;
      studentRecordForm.elements.namedItem("matricNumber").value =
        student.matricNumber;
      studentRecordForm.elements.namedItem("fullName").value = student.fullName;
      studentRecordForm.elements.namedItem("department").value = student.department;
      studentRecordForm.elements.namedItem("email").value = student.email;
      studentRecordForm.elements.namedItem("phone").value = student.phone;
      document.querySelector("#student-record-heading").textContent = isNew
        ? "Create student record"
        : "Edit student record";
      studentRecordForm.hidden = false;
    }

    studentRecordForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      if (!studentRecordForm.reportValidity()) return;
      const fields = new FormData(studentRecordForm);
      const matricNumber = fields.get("matricNumber");
      const submit = studentRecordForm.querySelector('[type="submit"]');
      submit.disabled = true;
      studentLookupMessage.textContent = "Saving student record...";
      try {
        await requestJson(
          studentRecordIsNew
            ? "/api/staff/students"
            : `/api/staff/students?matric=${encodeURIComponent(matricNumber)}`,
          {
            method: studentRecordIsNew ? "POST" : "PATCH",
            body: JSON.stringify({
              matricNumber,
              fullName: fields.get("fullName"),
              department: fields.get("department"),
              email: fields.get("email"),
              phone: fields.get("phone"),
            }),
          },
        );
        studentRecordIsNew = false;
        studentLookupMessage.textContent = "Student record saved.";
      } catch (error) {
        studentLookupMessage.textContent = error.message;
      } finally {
        submit.disabled = false;
      }
    });

    createAdminForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      if (!createAdminForm.reportValidity()) return;
      const fields = new FormData(createAdminForm);
      const password = fields.get("password");
      if (password !== fields.get("password-confirm")) {
        createAdminMessage.textContent = "The passwords do not match.";
        return;
      }
      const submit = createAdminForm.querySelector('[type="submit"]');
      submit.disabled = true;
      createAdminMessage.textContent = "Creating admin account...";
      try {
        await requestJson("/api/staff/admins", {
          method: "POST",
          body: JSON.stringify({
            username: fields.get("username"),
            password,
          }),
        });
        createAdminForm.reset();
        createAdminMessage.textContent = "Admin account created.";
        await loadAdmins();
      } catch (error) {
        createAdminMessage.textContent = error.message;
      } finally {
        submit.disabled = false;
      }
    });
  }

  async function requestJson(url, options = {}) {
    const apiUrl = new URL("api.php", document.baseURI);
    apiUrl.searchParams.set("route", url);
    const response = await fetch(apiUrl, {
      credentials: "same-origin",
      cache: "no-store",
      ...options,
      headers: {
        ...(options.body ? { "Content-Type": "application/json" } : {}),
        ...options.headers,
      },
    });
    let result;
    try {
      result = await response.json();
    } catch {
      throw new Error("The server returned an unreadable response.");
    }
    if (!response.ok)
    {
      const error = new Error(result.error || "The request could not be completed.");
      error.status = response.status;
      throw error;
    }
    return result;
  }

  const reportForm = document.querySelector("#report-form");
  if (reportForm) {
    const contactFields = document.querySelector("#contact-fields");
    reportForm
      .querySelectorAll('input[name="report-mode"]')
      .forEach((radio) => {
        radio.addEventListener("change", () => {
          contactFields.hidden = radio.value !== "named" || !radio.checked;
        });
      });

    reportForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      if (!reportForm.reportValidity()) return;
      const button = reportForm.querySelector('[type="submit"]');
      const result = document.querySelector("#report-result");
      const fields = new FormData(reportForm);
      button.disabled = true;
      result.hidden = true;
      button.textContent = "Submitting...";
      try {
        const report = await requestJson("/api/reports", {
          method: "POST",
          body: JSON.stringify({
            mode: fields.get("report-mode"),
            contactName: fields.get("contact-name"),
            contactEmail: fields.get("contact-email"),
            incidentType: fields.get("incident-type"),
            incidentDate: fields.get("incident-date"),
            location: fields.get("incident-location"),
            details: fields.get("incident-details"),
          }),
        });
        result.replaceChildren();
        const confirmation = document.createElement("strong");
        confirmation.textContent = "Report received. Save this reference: ";
        const reference = document.createElement("code");
        reference.textContent = report.reference;
        const trackLink = document.createElement("a");
        trackLink.href = `track.html?reference=${encodeURIComponent(report.reference)}`;
        trackLink.textContent = "Track your report";
        result.append(confirmation, reference, document.createElement("br"), trackLink);
        if (report.emailSent === true || report.emailSent === false) {
          const emailNotice = document.createElement("p");
          emailNotice.className = "field-help";
          emailNotice.textContent = report.emailSent
            ? "A receipt was sent to your email address."
            : "Your report was saved, but the receipt email could not be sent. Keep your reference to track it.";
          result.append(emailNotice);
        }
        result.hidden = false;
        result.focus();
        reportForm.reset();
        contactFields.hidden = true;
      } catch (error) {
        result.textContent = error.message;
        result.hidden = false;
        result.focus();
      } finally {
        button.disabled = false;
        button.innerHTML = 'Submit report <span aria-hidden="true">→</span>';
      }
    });
  }

  const trackForm = document.querySelector("#track-form");
  if (trackForm) {
    const field = document.querySelector("#report-reference");
    const message = document.querySelector("#track-message");
    const result = document.querySelector("#tracked-report");
    const referenceParam = new URLSearchParams(location.search).get("reference");
    if (referenceParam) field.value = referenceParam;

    trackForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      if (!trackForm.reportValidity()) return;
      const button = trackForm.querySelector('[type="submit"]');
      button.disabled = true;
      result.hidden = true;
      message.textContent = "Checking report status...";
      try {
        const report = await requestJson(
          `/api/reports/${encodeURIComponent(field.value.trim().toUpperCase())}`,
        );
        document.querySelector("#tracked-reference").textContent =
          `Report ${report.reference}`;
        document.querySelector("#tracked-type").textContent =
          report.incidentType;
        const status = document.querySelector("#tracked-status");
        status.textContent = report.status;
        status.classList.toggle(
          "status-green",
          report.status === "Support offered" || report.status === "Closed",
        );
        const historyList = document.querySelector("#tracked-history");
        historyList.replaceChildren();
        report.history.forEach((entry, index) => {
          const item = document.createElement("li");
          item.className =
            index === report.history.length - 1
              ? "current"
              : "complete";
          const dot = document.createElement("span");
          dot.className = "timeline-dot";
          dot.textContent = index === report.history.length - 1 ? "•" : "✓";
          const content = document.createElement("div");
          const title = document.createElement("h3");
          title.textContent = entry.status;
          const changedAt = document.createElement("time");
          changedAt.dateTime = entry.changedAt;
          changedAt.textContent = new Date(entry.changedAt).toLocaleString();
          const description = document.createElement("p");
          description.textContent =
            index === 0
              ? "Your report was received."
              : `The report status was updated to ${entry.status}.`;
          content.append(title, changedAt, description);
          item.append(dot, content);
          historyList.append(item);
        });
        document.querySelector("#tracked-updated").textContent =
          `Last updated ${new Date(report.updatedAt).toLocaleString()}`;
        result.hidden = false;
        message.textContent = "";
      } catch (error) {
        message.textContent = error.message;
      } finally {
        button.disabled = false;
      }
    });
  }

  const staffLoginForm = document.querySelector("#staff-login-form");
  if (staffLoginForm) {
    const loginPanel = document.querySelector("#staff-login-panel");
    const setupPanel = document.querySelector("#staff-setup-panel");
    const dashboard = document.querySelector("#staff-dashboard");
    const logoutButton = document.querySelector("#staff-logout");
    const profileLink = document.querySelector("#staff-profile-link");
    const studentRecordsLink = document.querySelector("#staff-student-records-link");
    const loginMessage = document.querySelector("#staff-login-message");
    const setupForm = document.querySelector("#staff-setup-form");
    const setupMessage = document.querySelector("#staff-setup-message");
    const loadMessage = document.querySelector("#staff-load-message");
    const reportList = document.querySelector("#staff-report-list");
    const reportCount = document.querySelector("#staff-report-count");
    const searchField = document.querySelector("#staff-search");
    const statusFilter = document.querySelector("#staff-status-filter");
    const statuses = ["Received", "In review", "Support offered", "Closed"];
    let reports = [];

    const showDashboard = async () => {
      loginPanel.hidden = true;
      setupPanel.hidden = true;
      dashboard.hidden = false;
      logoutButton.hidden = false;
      profileLink.hidden = false;
      studentRecordsLink.hidden = false;
      await loadReports();
    };

    setupForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      if (!setupForm.reportValidity()) return;
      const fields = new FormData(setupForm);
      const password = fields.get("password");
      if (password !== fields.get("password-confirm")) {
        setupMessage.textContent = "The passwords do not match.";
        return;
      }
      const submit = setupForm.querySelector('[type="submit"]');
      submit.disabled = true;
      setupMessage.textContent = "Creating the first admin...";
      try {
        await requestJson("/api/staff/setup", {
          method: "POST",
          body: JSON.stringify({
            username: fields.get("username"),
            password,
          }),
        });
        setupForm.reset();
        setupMessage.textContent = "";
        await showDashboard();
      } catch (error) {
        setupMessage.textContent = error.message;
      } finally {
        submit.disabled = false;
      }
    });

    const addReportField = (container, label, value) => {
      const row = document.createElement("p");
      const heading = document.createElement("b");
      heading.textContent = `${label}: `;
      row.append(heading, document.createTextNode(value || "Not provided"));
      container.append(row);
    };

    const renderReports = () => {
      const query = searchField.value.trim().toLowerCase();
      const selectedStatus = statusFilter.value;
      const visibleReports = reports.filter((report) => {
        const matchesQuery =
          `${report.reference} ${report.incidentType}`.toLowerCase().includes(query);
        return (
          matchesQuery &&
          (selectedStatus === "all" || report.status === selectedStatus)
        );
      });
      reportCount.textContent = `${visibleReports.length} of ${reports.length}`;
      reportList.replaceChildren();
      if (visibleReports.length === 0) {
        const empty = document.createElement("div");
        empty.className = "staff-empty";
        const heading = document.createElement("h3");
        heading.textContent = reports.length ? "No matching reports" : "No reports yet";
        const text = document.createElement("p");
        text.textContent = reports.length
          ? "Try a different search or status filter."
          : "Student submissions will appear here.";
        empty.append(heading, text);
        reportList.append(empty);
        return;
      }

      visibleReports.forEach((report) => {
        const card = document.createElement("article");
        card.className = "staff-report-card";

        const top = document.createElement("div");
        top.className = "staff-report-top";
        const heading = document.createElement("h3");
        heading.textContent = report.reference;
        const badge = document.createElement("span");
        badge.className = "status-pill";
        if (report.status === "Support offered" || report.status === "Closed")
          badge.classList.add("status-green");
        badge.textContent = report.status;
        top.append(heading, badge);

        const received = document.createElement("p");
        received.className = "staff-report-date";
        received.textContent = `Received ${new Date(report.createdAt).toLocaleString()}`;

        const facts = document.createElement("div");
        facts.className = "staff-report-facts";
        [
          ["Incident type", report.incidentType],
          ["Incident date", report.incidentDate],
          ["Reporter", report.anonymous ? "Anonymous" : "Named report"],
        ].forEach(([label, value]) => {
          const item = document.createElement("div");
          const name = document.createElement("span");
          name.textContent = label;
          const content = document.createElement("b");
          content.textContent = value;
          item.append(name, content);
          facts.append(item);
        });

        const disclosure = document.createElement("details");
        disclosure.className = "staff-report-disclosure";
        const summary = document.createElement("summary");
        summary.textContent = "View report details and contact information";
        const fields = document.createElement("div");
        fields.className = "staff-report-fields";
        addReportField(fields, "Location", report.location);
        addReportField(fields, "Name", report.anonymous ? "" : report.contactName);
        addReportField(
          fields,
          "Email",
          report.anonymous ? "" : report.contactEmail,
        );
        addReportField(fields, "What happened", report.details);
        disclosure.append(summary, fields);

        const statusLabel = document.createElement("label");
        statusLabel.className = "field-label staff-status-label";
        statusLabel.textContent = "Update status";
        const statusSelect = document.createElement("select");
        statusSelect.setAttribute(
          "aria-label",
          `Status for report ${report.reference}`,
        );
        statuses.forEach((value) => {
          const option = document.createElement("option");
          option.value = value;
          option.textContent = value;
          option.selected = value === report.status;
          statusSelect.append(option);
        });
        statusLabel.append(statusSelect);
        const save = document.createElement("button");
        save.className = "button button-primary";
        save.type = "button";
        save.disabled = true;
        save.textContent = "Save status";
        statusSelect.addEventListener("change", () => {
          save.disabled = statusSelect.value === report.status;
        });
        const updateMessage = document.createElement("p");
        updateMessage.className = "field-help staff-update-message";
        updateMessage.setAttribute("role", "status");
        save.addEventListener("click", async () => {
          save.disabled = true;
          updateMessage.textContent = "Saving status...";
          try {
            const result = await requestJson(
              `/api/staff/reports/${encodeURIComponent(report.reference)}`,
              {
                method: "PATCH",
                body: JSON.stringify({ status: statusSelect.value }),
              },
            );
            await loadReports();
            loadMessage.textContent = result.emailSent === false
              ? "Status saved, but the reporter email could not be sent."
              : result.emailSent === true
                ? "Status saved and reporter notified by email."
                : "Status updated.";
          } catch (error) {
            updateMessage.textContent = error.message;
            save.disabled = false;
          }
        });
        const actions = document.createElement("div");
        actions.className = "staff-report-actions";
        actions.append(statusLabel, save, updateMessage);
        card.append(top, received, facts, disclosure, actions);
        reportList.append(card);
      });
    };

    const loadReports = async () => {
      loadMessage.textContent = "Loading reports...";
      try {
        const result = await requestJson("/api/staff/reports");
        reports = result.reports;
        document.querySelector("#count-received").textContent = reports.filter(
          (report) => report.status === "Received",
        ).length;
        document.querySelector("#count-review").textContent = reports.filter(
          (report) => report.status === "In review",
        ).length;
        document.querySelector("#count-support").textContent = reports.filter(
          (report) => report.status === "Support offered",
        ).length;
        document.querySelector("#count-total").textContent = reports.length;
        renderReports();
        loadMessage.textContent = "";
      } catch (error) {
        loadMessage.textContent = error.message;
      }
    };

    searchField.addEventListener("input", renderReports);
    statusFilter.addEventListener("change", renderReports);

    staffLoginForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      if (!staffLoginForm.reportValidity()) return;
      const submit = staffLoginForm.querySelector('[type="submit"]');
      const fields = new FormData(staffLoginForm);
      submit.disabled = true;
      loginMessage.textContent = "Signing in...";
      try {
        await requestJson("/api/staff/login", {
          method: "POST",
          body: JSON.stringify({
            username: fields.get("username"),
            password: fields.get("password"),
          }),
        });
        staffLoginForm.reset();
        loginMessage.textContent = "";
        await showDashboard();
      } catch (error) {
        loginMessage.textContent = error.message;
      } finally {
        submit.disabled = false;
      }
    });

    logoutButton.addEventListener("click", async () => {
      try {
        await requestJson("/api/staff/logout", { method: "POST" });
        dashboard.hidden = true;
        loginPanel.hidden = false;
        logoutButton.hidden = true;
        profileLink.hidden = true;
        studentRecordsLink.hidden = true;
        const menu = document.querySelector(".menu-toggle");
        menu?.setAttribute("aria-expanded", "false");
        nav?.classList.remove("open");
      } catch (error) {
        loadMessage.textContent = error.message;
      }
    });

    Promise.all([
      requestJson("/api/staff/session"),
      requestJson("/api/staff/setup"),
    ])
      .then(async ([session, setup]) => {
        if (session.authenticated) {
          await showDashboard();
          return;
        }
        loginPanel.hidden = setup.setupAvailable;
        setupPanel.hidden = !setup.setupAvailable;
      })
      .catch((error) => {
        loginMessage.textContent = `Cannot connect to the local server: ${error.message}`;
      });
  }
})();
