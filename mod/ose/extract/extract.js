/**
 * Script de l'extrait annuel HTML (mod_ose), intégré tel quel dans chaque extrait.
 *
 * Amélioration facultative : sans lui tout l'extrait se lit et l'image conforme du tableau
 * CNECA se télécharge en SVG. Il ajoute l'impression, la copie des tableaux pour Word (HTML et
 * texte tabulé) et, pour l'image conforme, la copie en PNG et le téléchargement en JPEG.
 */
(function() {
  "use strict";

  var body = document.body;
  Array.prototype.forEach.call(document.querySelectorAll(".js-only"), function(node) {
    node.hidden = false;
  });

  var print = document.querySelector("[data-print]");
  if (print) {
    print.addEventListener("click", function() {
      // À l'impression, les blocs repliés s'ouvrent : rien ne manque sur le papier.
      Array.prototype.forEach.call(document.querySelectorAll("details"), function(d) {
        d.open = true;
      });
      window.print();
    });
  }

  var say = function(node, text) {
    if (!node) {
      return;
    }
    node.textContent = text;
    setTimeout(function() {
      node.textContent = "";
    }, 6000);
  };

  // Copie d'un tableau : HTML (mise en forme conservée dans Word) et texte tabulé.
  var copyTable = function(table, msg) {
    var html = "<table border=\"1\" cellspacing=\"0\" style=\"border-collapse:collapse;font-family:Arial,sans-serif;" +
      "font-size:9pt\">" + table.innerHTML + "</table>";
    var text = Array.prototype.map.call(table.rows, function(row) {
      return Array.prototype.map.call(row.cells, function(cell) {
        return cell.textContent.replace(/[\t\n]+/g, " ").trim();
      }).join("\t");
    }).join("\n");
    var fallback = function() {
      var div = document.createElement("div");
      div.innerHTML = html;
      div.style.position = "fixed";
      div.style.left = "-9999px";
      body.appendChild(div);
      var range = document.createRange();
      range.selectNodeContents(div);
      var sel = window.getSelection();
      sel.removeAllRanges();
      sel.addRange(range);
      var ok = document.execCommand("copy");
      sel.removeAllRanges();
      div.remove();
      say(msg, ok ? body.dataset.copied : body.dataset.copyfailed);
    };
    if (navigator.clipboard && typeof ClipboardItem !== "undefined") {
      navigator.clipboard.write([new ClipboardItem({
        "text/html": new Blob([html], {type: "text/html"}),
        "text/plain": new Blob([text], {type: "text/plain"})
      })]).then(function() {
        say(msg, body.dataset.copied);
      }, fallback);
    } else {
      fallback();
    }
  };
  Array.prototype.forEach.call(document.querySelectorAll("[data-copy]"), function(button) {
    button.addEventListener("click", function() {
      var table = document.getElementById(button.dataset.copy);
      if (table) {
        copyTable(table, button.parentNode.querySelector(".msg"));
      }
    });
  });

  // Image conforme du tableau CNECA : l'image SVG intégrée est convertie par le navigateur,
  // sans rien redessiner, en PNG (presse-papiers) ou en JPEG (téléchargement).
  Array.prototype.forEach.call(document.querySelectorAll("[data-cneca-image]"), function(actions) {
    var section = actions.parentNode;
    var img = section.querySelector("[data-cneca-img]");
    var msg = actions.querySelector(".msg");
    var details = section.querySelector(".apercu-cneca");
    if (!img) {
      return;
    }
    var toBlob = function(type) {
      return new Promise(function(resolve, reject) {
        var draw = function() {
          var scale = 2;
          var canvas = document.createElement("canvas");
          canvas.width = (img.naturalWidth || 1120) * scale;
          canvas.height = (img.naturalHeight || 800) * scale;
          var ctx = canvas.getContext("2d");
          ctx.fillStyle = "#ffffff";
          ctx.fillRect(0, 0, canvas.width, canvas.height);
          ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
          canvas.toBlob(function(blob) {
            if (blob) {
              resolve(blob);
            } else {
              reject(new Error("conversion"));
            }
          }, type, 0.92);
        };
        if (img.complete && img.naturalWidth) {
          draw();
        } else {
          img.addEventListener("load", draw, {once: true});
          img.addEventListener("error", reject, {once: true});
        }
      });
    };
    var refused = function() {
      if (details) {
        details.open = true;
      }
      say(msg, actions.dataset.copyfailed);
    };
    var copy = actions.querySelector("[data-cneca-copy]");
    if (copy) {
      copy.addEventListener("click", function() {
        if (!navigator.clipboard || typeof ClipboardItem === "undefined") {
          refused();
          return;
        }
        // ClipboardItem reçoit la promesse elle-même, comme l'exige Safari.
        navigator.clipboard.write([new ClipboardItem({"image/png": toBlob("image/png")})]).then(function() {
          say(msg, actions.dataset.copied);
        }, refused);
      });
    }
    var jpeg = actions.querySelector("[data-cneca-jpeg]");
    if (jpeg) {
      jpeg.addEventListener("click", function(e) {
        e.preventDefault();
        toBlob("image/jpeg").then(function(blob) {
          var a = document.createElement("a");
          a.href = URL.createObjectURL(blob);
          a.download = actions.dataset.file + ".jpg";
          body.appendChild(a);
          a.click();
          setTimeout(function() {
            URL.revokeObjectURL(a.href);
            a.remove();
          }, 1000);
        }, refused);
      });
    }
  });
})();
