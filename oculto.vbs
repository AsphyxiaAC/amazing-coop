Set fso = CreateObject("Scripting.FileSystemObject")
ruta = fso.GetParentFolderName(WScript.ScriptFullName) & "\actualizar.bat"
CreateObject("WScript.Shell").Run """" & ruta & """ auto", 0, False
