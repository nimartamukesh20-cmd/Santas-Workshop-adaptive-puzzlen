let boardSize = 4;
let theme = "winter";
let hintsLeft = 4;
let board = [];

function createBoard() {
    board = [];
    let totalTiles = boardSize * boardSize;
    for (let i = 1; i < totalTiles; i++) {
        board.push(i);
    }
    board.push(0); 
}
let moves = 0;
let secs = 0;
let timer=null;
let gameStarted = false;

function startTime(){
    if (timer!==null){clearInterval(timer);}
    secs=0;
    timer=setInterval(function(){
        secs++;
        let mins = Math.floor(secs/60);
        let remainingSecs = secs%60;
        document.getElementById("time").textContent = String(mins).padStart(2, "0") + ":" + String(remainingSecs).padStart(2, "0");
    }, 1000);
}

function setHints(){
    if (boardSize==3){hintsLeft=5;}
    else if (boardSize==4){hintsLeft=4;}
    else if (boardSize==6){hintsLeft=3;}
    else if (boardSize==8){hintsLeft=2;}
    else {hintsLeft=1;}
    document.getElementById("hints").textContent = hintsLeft;
    document.getElementById("hint").disabled = false;
}

function drawBoard() {
    const boardContainer = document.getElementById('board');
    boardContainer.style.gridTemplateColumns = `repeat(${boardSize}, 1fr)`;
    boardContainer.style.gridTemplateRows = `repeat(${boardSize}, 1fr)`;
    boardContainer.innerHTML = '';
    const tileSize = 500 / boardSize;
    let emptyIndex = board.indexOf(0);
    for (let i = 0; i < board.length; i++) {
        const tile = document.createElement('div');
        tile.classList.add('tile');
        if (isAdjacent(i, emptyIndex)) { tile.classList.add("movable"); } else { tile.classList.remove("movable"); }
        tile.style.backgroundImage = `url("images/${theme}.jpg")`;
        const value = board[i];
        if (value == 0) {
            tile.classList.add('empty');
        } else {
            tile.textContent = value;
            const row = Math.floor((value - 1) / boardSize);
            const col = (value - 1) % boardSize;
            tile.style.backgroundPosition=`-${col*tileSize}px -${row*tileSize}px`;
        }
        tile.addEventListener('click', function() { moveTile(i); });
        boardContainer.appendChild(tile);
    }
}
createBoard();
setHints();
drawBoard();

function moveTile(index) {
    let emptyIndex = board.indexOf(0);
    if (isAdjacent(index, emptyIndex)) {
        let temp = board[index];
        board[index] = board[emptyIndex];
        board[emptyIndex] = temp;
        moves++;
        document.getElementById('moves').textContent = moves;

        if (checkWin()) {
            clearInterval(timer);
            celebrate();
        }
        else {
            drawBoard();
        }
    }
}

function isAdjacent(index1, index2) {
    let row1 = Math.floor(index1 / boardSize);
    let col1 = index1 % boardSize;
    let row2 = Math.floor(index2 / boardSize);
    let col2 = index2 % boardSize;
    if (row1 === row2 && Math.abs(col1 - col2) === 1) {
        return true;
    }
    if (col1 === col2 && Math.abs(row1 - row2) === 1) {
        return true;
    }
    return false;
}

function shuffleBoard() {
    for (let i=0; i<500; i++) {
        let emptyIndex = board.indexOf(0);
        let neighbor = [];
        let row = Math.floor(emptyIndex / boardSize);
        let col = emptyIndex % boardSize;
        if (row>0){neighbor.push(emptyIndex - boardSize);} //up
        if (row<boardSize-1){neighbor.push(emptyIndex + boardSize);} //down
        if (col>0){neighbor.push(emptyIndex - 1);} //left
        if (col<boardSize-1){neighbor.push(emptyIndex + 1);} //right
        let randomNeighbor = neighbor[Math.floor(Math.random() * neighbor.length)];
        let temp = board[randomNeighbor];
        board[randomNeighbor] = board[emptyIndex];
        board[emptyIndex] = temp;
    }
    moves = 0;
    document.getElementById('moves').textContent = moves;
    drawBoard();
}
document.getElementById('shuffle').addEventListener('click', shuffleBoard);

document.getElementById("start").addEventListener('click', function() {
    moves = 0;
    document.getElementById('moves').textContent = moves;
    gameStarted = true;
    shuffleBoard();
    startTime();
    setHints();

    let music = document.getElementById("bgmusic");
    music.play();
});

function checkWin() {
    let solved = [];
    let totalTiles = boardSize * boardSize;
    for (let i = 1; i < totalTiles; i++) {
        solved.push(i);
    }
    solved.push(0);
    for (let i = 0; i < board.length; i++) {
        if (board[i] !== solved[i]) {
            return false;
        }
    }
    return true;
}

function celebrate() {
    document.getElementById("bgmusic").pause();
    document.getElementById("result").innerHTML = 
     "Difficulty: " + boardSize + "x" + boardSize + "<br>" +
     "Moves: " + moves + "<br>" +
     "Time: " + document.getElementById("time").textContent;
    document.getElementById("message").classList.remove("hidden");
}

document.getElementById("playAgain").addEventListener('click', function() {
    document.getElementById("message").classList.add("hidden");
    shuffleBoard();
    startTime();
    document.getElementById("bgmusic").play();
});

document.getElementById("size").addEventListener('change', function() {
    boardSize = Number(this.value);
    createBoard();
    setHints();
    drawBoard();
});

document.getElementById("theme").addEventListener('change', function() {
    theme = this.value;
    drawBoard();
});

document.getElementById("hint").addEventListener("click", function(){
    if (hintsLeft == 0) {
        alert("No hints left!");
        return;
    }
    hintsLeft--;
    document.getElementById("hints").textContent = hintsLeft;
    let boardDiv = document.getElementById("board");
    boardDiv.style.visibility = "hidden";
    let img = document.createElement("img");
    img.id = "tempPreview";
    img.src = "images/" + theme + ".jpg";
    img.style.width = "500px";
    img.style.height = "500px";
    img.style.borderRadius="10px";
    boardDiv.parentNode.insertBefore(img, boardDiv);

    setTimeout(function(){
        img.remove();
        boardDiv.style.visibility = "visible";
    }, 3000);
    if (hintsLeft == 0){
        document.getElementById("hint").disabled=true;
    }
})

document.getElementById("restart").addEventListener('click', function() {
    clearInterval(timer);
    document.getElementById("bgmusic").pause();
    document.getElementById("bgmusic").currentTime = 0;
    moves=0;
    secs=0;
    document.getElementById("moves").textContent = moves;
    document.getElementById("time").textContent = "00:00";
    createBoard();
    drawBoard();
});

document.getElementById("giveup").addEventListener('click', function() {
    clearInterval(timer);
    document.getElementById("bgmusic").pause();
    board =[];
    let totalTiles = boardSize * boardSize;
    for (let i = 1; i < totalTiles; i++) {
        board.push(i);
    }
    board.push(0);
    drawBoard();
    alert("You gave up! The puzzle has been reset.");
});

document.getElementById("music").addEventListener("click", function(){
    let music = document.getElementById("bgmusic");
    if (music.paused){
        music.play();
        this.textContent = "🔉Music ON";
    }
    else{
        music.pause();
        this.textContent = "🔈Music OFF";
    }
});