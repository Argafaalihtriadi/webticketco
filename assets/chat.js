const conn = new WebSocket("ws://localhost:8080/chat");

conn.onmessage = (e) => {
  const data = JSON.parse(e.data);
  document.getElementById("chat-box").innerHTML += data.html;
};

document.getElementById("chatForm").onsubmit = async (e) => {
  e.preventDefault();
  let fd = new FormData(e.target);

  const res = await fetch("chat/upload.php", {
    method: "POST",
    body: fd,
  });

  const result = await res.json();
  conn.send(JSON.stringify(result));
  e.target.reset();
};
