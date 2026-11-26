(function () {
  "use strict";
  var authEndpoint = new URL("auth.php", document.currentScript.src).href;

  function redirectToPhpBackend() {
    var filePath = decodeURIComponent(window.location.pathname).replace(/\\/g, "/");
    var projectPath = filePath.toLowerCase().indexOf("/pharmatrack/");
    if (projectPath === -1) {
      throw new Error("Could not locate the PharmaTrack folder under the XAMPP web root.");
    }

    var serverUrl = "http://localhost" + filePath.slice(projectPath) +
      window.location.search + window.location.hash;
    window.location.replace(serverUrl);
  }

  async function post(data) {
    if (window.location.protocol === "file:") {
      throw new Error("Opening the page as a file cannot access the PHP database. Start Apache in XAMPP and open the page through the local web server.");
    }

    var response = await fetch(authEndpoint, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json", "Accept": "application/json" },
      body: JSON.stringify(data)
    });
    var result = await response.json();
    return { ok: response.ok, data: result };
  }

  window.PharmaTrackFileAuth = { post: post };

  if (window.location.protocol === "file:") {
    redirectToPhpBackend();
  }
})();
